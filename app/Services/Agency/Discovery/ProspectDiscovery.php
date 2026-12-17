<?php

namespace App\Services\Agency\Discovery;

use App\Contracts\Agency\BusinessFinder;
use App\Enums\AgencyMarket;
use App\Enums\Entitlement;
use App\Enums\ProspectSource;
use App\Enums\ProspectStage;
use App\Jobs\Agency\RunProspectSearch;
use App\Models\Prospect;
use App\Models\ProspectSearch;
use App\Models\User;
use App\Models\Workspace;
use App\Services\Agency\ProspectImporter;
use App\Services\Billing\EntitlementService;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Arr;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Business discovery: start a search (within the plan's monthly allowance),
 * run it in the background, and add the chosen results as prospects.
 */
class ProspectDiscovery
{
    /**
     * What to search for in each market.
     */
    public const CATEGORY_QUERIES = [
        'real_estate' => 'real estate agencies',
        'hotels' => 'hotels',
        'restaurants' => 'restaurants and event venues',
        'commercial' => 'office spaces and coworking',
        'schools' => 'schools',
        'automotive' => 'car dealerships',
        'other' => 'businesses',
    ];

    public const WEBSITE_FILTERS = ['any', 'with', 'without'];

    public const RESULT_SIZES = [20, 50, 100];

    public const RATINGS = [3.0, 3.5, 4.0, 4.5];

    /** Distances offered for "within X miles of" searches. */
    public const RADII = [1, 3, 5, 10, 25, 50];

    /** Kinds of business one search can cover. */
    public const MAX_TERMS = 5;

    public function __construct(
        protected BusinessFinder $finder,
        protected EntitlementService $entitlements,
        protected ProspectImporter $importer,
        protected Geocoder $geocoder,
    ) {}

    public function isAvailable(): bool
    {
        return $this->finder->isConfigured();
    }

    /**
     * @param  array{category: string|null, keyword: string|null, location: string, max_results: int, min_rating: float|null, min_reviews: int|null, website: string, terms?: list<array{keyword: string, category: string|null}>, radius_miles?: int|null, near?: string|null}  $criteria
     *
     * @throws ValidationException
     */
    public function start(Workspace $workspace, User $user, array $criteria): ProspectSearch
    {
        if (! $this->isAvailable()) {
            throw ValidationException::withMessages(['location' => __('Business search is not set up yet.')]);
        }

        $this->entitlements->ensureCanAdd($workspace->id, Entitlement::ProspectSearchesPerMonth);

        // Find the centre before anything is spent on the search.
        $centre = null;

        if (! empty($criteria['radius_miles'])) {
            $near = $criteria['near'] ?? null;
            $centre = $this->geocoder->locate($near ? "{$near}, {$criteria['location']}" : $criteria['location']);

            if ($centre === null) {
                throw ValidationException::withMessages(['near' => __('We could not find that point on the map. Try a street address or ZIP code.')]);
            }
        }

        $search = new ProspectSearch([
            'category' => $criteria['category'],
            'keyword' => $criteria['keyword'],
            'location' => $criteria['location'],
            'filters' => [
                ...Arr::only($criteria, ['max_results', 'min_rating', 'min_reviews', 'website', 'terms']),
                ...($centre ? ['radius_miles' => (int) $criteria['radius_miles'], 'near' => $criteria['near'] ?? null, 'centre' => $centre] : []),
            ],
            'provider' => $this->finder->name(),
            'status' => ProspectSearch::QUEUED,
        ]);
        $search->workspace_id = $workspace->id;
        $search->user_id = $user->id;
        $search->save();

        try {
            RunProspectSearch::dispatch($search);
        } catch (Throwable $exception) {
            report($exception);
            $this->fail($search, __('The search could not be started. Please try again in a moment.'));
        }

        return $search;
    }

    /**
     * Start the search with the provider, or check on it. Returns true while
     * there is still work to do, so the job can come back later.
     *
     * The provider takes one kind of business at a time, so several kinds are
     * searched in turn and the results merged.
     */
    public function run(ProspectSearch $search): bool
    {
        $search->refresh();

        if (! $search->isPending()) {
            return false;
        }

        $filters = $search->filters ?? [];
        $terms = $this->terms($search);
        $step = (int) ($filters['step'] ?? 0);

        try {
            $result = $search->provider_job_id
                ? $this->finder->poll($search->provider_job_id)
                : $this->finder->start(new BusinessQuery(
                    keyword: $terms[$step]['keyword'],
                    location: $search->location,
                    // "How many" is the total, shared between the kinds.
                    maxResults: (int) ceil((int) ($filters['max_results'] ?? 20) / count($terms)),
                    website: $filters['website'] ?? 'any',
                    minRating: isset($filters['min_rating']) ? (float) $filters['min_rating'] : null,
                ));
        } catch (RequestException $exception) {
            // Our own mistakes (bad key, rejected request) will not fix themselves.
            if ($exception->response->clientError() && $exception->response->status() !== 429) {
                report($exception);
                $this->fail($search, $exception->response->status() === 422
                    ? __('The search was rejected. Try a more specific location.')
                    : __('Business search is unavailable right now. Please try again later.'));

                return false;
            }

            throw $exception;
        }

        if ($result->status === FinderResult::FAILED) {
            if ($result->detail) {
                logger()->warning('Business search failed', ['search' => $search->ulid, 'detail' => $result->detail]);
            }

            $this->fail($search, $result->error ?? __('The search could not be completed. Please try again.'));

            return false;
        }

        if ($result->status === FinderResult::RUNNING) {
            $search->forceFill(['status' => ProspectSearch::RUNNING, 'provider_job_id' => $result->jobId ?? $search->provider_job_id])->save();

            return true;
        }

        $results = array_column($search->results ?? [], null, 'place_id');

        foreach ($result->businesses as $business) {
            if ($this->matches($business, $filters)) {
                $results[$business->placeId] ??= [
                    ...$business->toArray(),
                    'market' => $terms[$step]['category'],
                    'distance_miles' => $this->distance($business, $filters),
                ];
            }
        }

        $more = $step + 1 < count($terms);

        // Nearest first.
        if (isset($filters['centre'])) {
            uasort($results, fn (array $a, array $b): int => ($a['distance_miles'] ?? 0) <=> ($b['distance_miles'] ?? 0));
        }

        $search->forceFill([
            'status' => $more ? ProspectSearch::RUNNING : ProspectSearch::COMPLETED,
            'filters' => [...$filters, 'step' => $more ? $step + 1 : $step],
            'provider_job_id' => $more ? null : ($result->jobId ?? $search->provider_job_id),
            'results' => array_values($results),
            'results_count' => count($results),
            'completed_at' => $more ? null : now(),
            'error' => null,
        ])->save();

        return $more;
    }

    /**
     * Results already paid for are kept: a search that breaks part way ends
     * with what it found.
     */
    public function fail(ProspectSearch $search, string $message): void
    {
        $found = filled($search->results);

        $search->forceFill([
            'status' => $found ? ProspectSearch::COMPLETED : ProspectSearch::FAILED,
            'error' => $found ? null : $message,
            'completed_at' => now(),
        ])->save();
    }

    /**
     * What a search looks for, one entry per kind of business.
     *
     * @return non-empty-list<array{keyword: string, category: string|null}>
     */
    public function terms(ProspectSearch $search): array
    {
        $terms = $search->filters['terms'] ?? [];

        return $terms !== [] ? $terms : [[
            'keyword' => $search->keyword ?: (self::CATEGORY_QUERIES[$search->category ?? 'other'] ?? 'businesses'),
            'category' => $search->category,
        ]];
    }

    /**
     * Add chosen results as prospects. Businesses already in the list are
     * skipped.
     *
     * @param  list<string>  $placeIds
     * @return array{added: int, skipped: int}
     */
    public function add(ProspectSearch $search, User $user, array $placeIds): array
    {
        $workspace = $search->workspace;
        $existing = $this->existingPlaceIds($search);
        $added = $skipped = 0;

        foreach ($search->results ?? [] as $result) {
            if (! in_array($result['place_id'], $placeIds, true)) {
                continue;
            }

            $data = [
                'name' => Str::limit((string) $result['name'], 160, ''),
                'category' => $this->categoryFor($search, $result),
                'phone' => $result['phone'] ? Str::limit((string) $result['phone'], 40, '') : null,
                'email' => isset($result['email']) && ContactEmail::isReal((string) $result['email']) ? Str::limit((string) $result['email'], 255, '') : null,
                'website' => $result['website'] ? Str::limit((string) $result['website'], 255, '') : null,
                'address' => $result['address'] ? Str::limit((string) $result['address'], 255, '') : null,
                'city' => $result['city'] ? Str::limit((string) $result['city'], 80, '') : null,
                'country' => $result['country'] ? Str::limit((string) $result['country'], 80, '') : null,
                'maps_url' => $result['maps_url'] ? Str::limit((string) $result['maps_url'], 2000, '') : null,
                'rating' => $result['rating'],
                'reviews_count' => $result['reviews_count'],
            ];

            if (in_array($result['place_id'], $existing, true) || $this->importer->alreadyListed($workspace, $data)) {
                $skipped++;

                continue;
            }

            $prospect = new Prospect([...$data, 'stage' => ProspectStage::New]);
            $prospect->forceFill([
                'workspace_id' => $workspace->id,
                'source' => ProspectSource::Discovery,
                'source_ref' => $result['place_id'],
                'retrieved_at' => $search->completed_at ?? now(),
                'assigned_to' => $user->id,
            ])->save();

            $existing[] = $result['place_id'];
            $added++;
        }

        $search->increment('added_count', $added);

        return ['added' => $added, 'skipped' => $skipped];
    }

    /**
     * Place ids from this search that are already prospects.
     *
     * @return list<string>
     */
    public function existingPlaceIds(ProspectSearch $search): array
    {
        $ids = array_column($search->results ?? [], 'place_id');

        if ($ids === []) {
            return [];
        }

        return array_values(array_filter(array_map(
            fn ($id): string => (string) $id,
            Prospect::where('workspace_id', $search->workspace_id)
                ->where('source', ProspectSource::Discovery)
                ->whereIn('source_ref', $ids)
                ->pluck('source_ref')
                ->all(),
        )));
    }

    public function keyword(ProspectSearch $search): string
    {
        return implode(', ', array_column($this->terms($search), 'keyword'));
    }

    /**
     * The market a found business is filed under: that of the kind it was
     * found by, otherwise a guess from what Google calls it.
     *
     * @param  array<string, mixed>  $result
     */
    protected function categoryFor(ProspectSearch $search, array $result): ?string
    {
        $market = $result['market'] ?? $search->category;

        return $market && $market !== AgencyMarket::Other->value
            ? $market
            : $this->importer->category($result['type'] ?? $search->keyword);
    }

    /**
     * @param  array{max_results?: int, min_rating?: float|null, min_reviews?: int|null, website?: string, radius_miles?: int, centre?: array{lat: float, lng: float}}  $filters
     */
    protected function matches(FoundBusiness $business, array $filters): bool
    {
        if ($business->closed) {
            return false;
        }

        if (isset($filters['min_reviews']) && ($business->reviewsCount ?? 0) < $filters['min_reviews']) {
            return false;
        }

        // A business with no position cannot be shown to be close enough.
        if (isset($filters['centre'], $filters['radius_miles'])) {
            $distance = $this->distance($business, $filters);

            if ($distance === null || $distance > $filters['radius_miles']) {
                return false;
            }
        }

        return match ($filters['website'] ?? 'any') {
            'with' => $business->website !== null,
            'without' => $business->website === null,
            default => true,
        };
    }

    /**
     * @param  array{centre?: array{lat: float, lng: float}}  $filters
     */
    protected function distance(FoundBusiness $business, array $filters): ?float
    {
        if (! isset($filters['centre']) || $business->latitude === null || $business->longitude === null) {
            return null;
        }

        return round(Geocoder::miles($filters['centre']['lat'], $filters['centre']['lng'], $business->latitude, $business->longitude), 1);
    }
}
