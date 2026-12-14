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

    public function __construct(
        protected BusinessFinder $finder,
        protected EntitlementService $entitlements,
        protected ProspectImporter $importer,
    ) {}

    public function isAvailable(): bool
    {
        return $this->finder->isConfigured();
    }

    /**
     * @param  array{category: string|null, keyword: string|null, location: string, max_results: int, min_rating: float|null, min_reviews: int|null, website: string}  $criteria
     *
     * @throws ValidationException
     */
    public function start(Workspace $workspace, User $user, array $criteria): ProspectSearch
    {
        if (! $this->isAvailable()) {
            throw ValidationException::withMessages(['location' => __('Business search is not set up yet.')]);
        }

        $this->entitlements->ensureCanAdd($workspace->id, Entitlement::ProspectSearchesPerMonth);

        $search = new ProspectSearch([
            'category' => $criteria['category'],
            'keyword' => $criteria['keyword'],
            'location' => $criteria['location'],
            'filters' => Arr::only($criteria, ['max_results', 'min_rating', 'min_reviews', 'website']),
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
     * the provider is still working, so the job can check again later.
     */
    public function run(ProspectSearch $search): bool
    {
        $search->refresh();

        if (! $search->isPending()) {
            return false;
        }

        $filters = $search->filters ?? [];

        try {
            $result = $search->provider_job_id
                ? $this->finder->poll($search->provider_job_id)
                : $this->finder->start(new BusinessQuery(
                    keyword: $this->keyword($search),
                    location: $search->location,
                    maxResults: (int) ($filters['max_results'] ?? 20),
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

        $results = array_values(array_map(
            fn (FoundBusiness $business): array => $business->toArray(),
            array_filter($result->businesses, fn (FoundBusiness $business): bool => $this->matches($business, $filters)),
        ));

        $search->forceFill([
            'status' => ProspectSearch::COMPLETED,
            'provider_job_id' => $result->jobId ?? $search->provider_job_id,
            'results' => $results,
            'results_count' => count($results),
            'completed_at' => now(),
            'error' => null,
        ])->save();

        return false;
    }

    public function fail(ProspectSearch $search, string $message): void
    {
        $search->forceFill([
            'status' => ProspectSearch::FAILED,
            'error' => $message,
            'completed_at' => now(),
        ])->save();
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
                'category' => $search->category && $search->category !== AgencyMarket::Other->value
                    ? $search->category
                    : $this->importer->category($result['type'] ?? $search->keyword),
                'phone' => $result['phone'] ? Str::limit((string) $result['phone'], 40, '') : null,
                'email' => isset($result['email']) && $result['email'] ? Str::limit((string) $result['email'], 255, '') : null,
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

    public function queryText(ProspectSearch $search): string
    {
        return "{$this->keyword($search)} in {$search->location}";
    }

    public function keyword(ProspectSearch $search): string
    {
        return $search->keyword ?: (self::CATEGORY_QUERIES[$search->category ?? 'other'] ?? 'businesses');
    }

    /**
     * @param  array{max_results?: int, min_rating?: float|null, min_reviews?: int|null, website?: string}  $filters
     */
    protected function matches(FoundBusiness $business, array $filters): bool
    {
        if ($business->closed) {
            return false;
        }

        if (isset($filters['min_reviews']) && ($business->reviewsCount ?? 0) < $filters['min_reviews']) {
            return false;
        }

        return match ($filters['website'] ?? 'any') {
            'with' => $business->website !== null,
            'without' => $business->website === null,
            default => true,
        };
    }
}
