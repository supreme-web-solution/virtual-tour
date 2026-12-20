<?php

namespace App\Services\Agency\Discovery;

use App\Enums\Entitlement;
use App\Enums\ProspectSource;
use App\Enums\ProspectStage;
use App\Jobs\Agency\RunDecisionMakerSearch;
use App\Models\Prospect;
use App\Models\ProspectSearch;
use App\Models\User;
use App\Models\Workspace;
use App\Services\Agency\ProspectImporter;
use App\Services\Billing\EntitlementService;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Decision maker search in two steps: find businesses with a website (the same
 * search as "Find businesses"), then look up the owners and managers of each.
 * The chosen businesses are added as prospects with those people named.
 */
class DecisionMakerDiscovery
{
    public const PROVIDER = 'mindcase-people';

    /** Few businesses have a listed owner or manager, so a bigger search gains little. */
    public const RESULT_SIZES = [20];

    public const PEOPLE_PER_COMPANY = [1, 3, 5];

    public function __construct(
        protected ProspectDiscovery $businesses,
        protected PeopleFinder $people,
        protected EntitlementService $entitlements,
        protected ProspectImporter $importer,
    ) {}

    public function isAvailable(): bool
    {
        return $this->businesses->isAvailable() && $this->people->isConfigured();
    }

    /**
     * @param  array{terms: list<array{keyword: string, category: string|null}>, location: string, max_results: int, people_per_company: int}  $criteria
     *
     * @throws ValidationException
     */
    public function start(Workspace $workspace, User $user, array $criteria): ProspectSearch
    {
        if (! $this->isAvailable()) {
            throw ValidationException::withMessages(['location' => __('Decision maker search is not set up yet.')]);
        }

        $this->entitlements->ensureCanAdd($workspace->id, Entitlement::ProspectSearchesPerMonth);

        $categories = array_unique(array_column($criteria['terms'], 'category'));

        $search = new ProspectSearch([
            'category' => count($categories) === 1 ? $categories[0] : null,
            'keyword' => $criteria['terms'][0]['keyword'],
            'location' => $criteria['location'],
            'filters' => [
                'max_results' => $criteria['max_results'],
                'website' => 'with',
                'terms' => $criteria['terms'],
                'people_per_company' => $criteria['people_per_company'],
                'stage' => 'companies',
            ],
            'provider' => self::PROVIDER,
            'status' => ProspectSearch::QUEUED,
        ]);
        $search->workspace_id = $workspace->id;
        $search->user_id = $user->id;
        $search->save();

        try {
            RunDecisionMakerSearch::dispatch($search);
        } catch (Throwable $exception) {
            report($exception);
            $this->fail($search, __('The search could not be started. Please try again in a moment.'));
        }

        return $search;
    }

    /**
     * Do the next piece of work. Returns true while there is more to do, so
     * the job can come back later.
     */
    public function run(ProspectSearch $search): bool
    {
        $search->refresh();

        if (! $search->isPending()) {
            return false;
        }

        if (($search->filters['stage'] ?? 'companies') === 'companies') {
            if ($this->businesses->run($search)) {
                return true;
            }

            $search->refresh();

            if ($search->status !== ProspectSearch::COMPLETED || $search->results_count === 0) {
                return false;
            }

            // The businesses are in; the people are next, so the search is not done.
            $search->forceFill([
                'status' => ProspectSearch::RUNNING,
                'provider_job_id' => null,
                'completed_at' => null,
                'filters' => [...($search->filters ?? []), 'stage' => 'people'],
            ])->save();
        }

        return $this->runPeople($search);
    }

    protected function runPeople(ProspectSearch $search): bool
    {
        $filters = $search->filters ?? [];
        $results = $search->results ?? [];
        $websites = array_values(array_unique(array_filter(array_column($results, 'website'))));

        try {
            $result = $search->provider_job_id
                ? $this->people->poll($search->provider_job_id)
                : $this->people->start($websites, (int) ($filters['people_per_company'] ?? 3));
        } catch (RequestException $exception) {
            if ($exception->response->clientError() && $exception->response->status() !== 429) {
                report($exception);
                $this->finishWithoutPeople($search, __('Decision makers could not be looked up right now. The businesses are still listed.'));

                return false;
            }

            throw $exception;
        }

        if ($result->status === PeopleResult::FAILED) {
            logger()->warning('Decision maker lookup failed', ['search' => $search->ulid, 'detail' => $result->detail]);
            $this->finishWithoutPeople($search, $result->error ?? __('Decision makers could not be looked up right now. The businesses are still listed.'));

            return false;
        }

        if ($result->status === PeopleResult::RUNNING) {
            $search->forceFill(['provider_job_id' => $result->jobId ?? $search->provider_job_id])->save();

            return true;
        }

        $byDomain = [];

        foreach ($result->people as $person) {
            $byDomain[$person['domain']][] = [
                'name' => $person['name'],
                'title' => $person['title'],
                'seniority' => $person['seniority'],
                'linkedin_url' => $person['linkedin_url'],
                'location' => $person['location'],
            ];
        }

        $kept = [];

        foreach ($results as $business) {
            $people = $byDomain[PeopleFinder::domain($business['website'] ?? null) ?? ''] ?? [];

            if ($people !== []) {
                $kept[] = [...$business, 'people' => $people];
            }
        }

        $search->forceFill([
            'status' => ProspectSearch::COMPLETED,
            'provider_job_id' => $result->jobId ?? $search->provider_job_id,
            'results' => $kept,
            'results_count' => count($kept),
            'completed_at' => now(),
            'error' => null,
        ])->save();

        return false;
    }

    /**
     * The businesses were found but the people could not be: keep what was
     * paid for and say so.
     */
    protected function finishWithoutPeople(ProspectSearch $search, string $message): void
    {
        $search->forceFill([
            'status' => ProspectSearch::FAILED,
            'error' => $message,
            'results' => [],
            'results_count' => 0,
            'completed_at' => now(),
        ])->save();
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
     * Add chosen businesses as prospects, with their decision makers in the
     * notes and the most senior one as the contact. Businesses already in the
     * list are skipped.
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

            $people = $result['people'] ?? [];
            $data = [
                'name' => Str::limit((string) $result['name'], 160, ''),
                'category' => $result['market'] ?? $search->category ?? $this->importer->category($result['type'] ?? $search->keyword),
                'contact_name' => isset($people[0]['name']) ? Str::limit((string) $people[0]['name'], 160, '') : null,
                'phone' => $result['phone'] ? Str::limit((string) $result['phone'], 40, '') : null,
                'email' => isset($result['email']) && ContactEmail::isReal((string) $result['email']) ? Str::limit((string) $result['email'], 255, '') : null,
                'website' => $result['website'] ? Str::limit((string) $result['website'], 255, '') : null,
                'address' => $result['address'] ? Str::limit((string) $result['address'], 255, '') : null,
                'city' => $result['city'] ? Str::limit((string) $result['city'], 80, '') : null,
                'country' => $result['country'] ? Str::limit((string) $result['country'], 80, '') : null,
                'maps_url' => $result['maps_url'] ? Str::limit((string) $result['maps_url'], 2000, '') : null,
                'rating' => $result['rating'],
                'reviews_count' => $result['reviews_count'],
                'notes' => $this->notes($people),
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
        return $this->businesses->existingPlaceIds($search);
    }

    /**
     * @param  list<array<string, mixed>>  $people
     */
    protected function notes(array $people): ?string
    {
        if ($people === []) {
            return null;
        }

        return "Decision makers:\n".implode("\n", array_map(
            fn (array $person): string => '- '.$person['name']
                .($person['title'] ? ", {$person['title']}" : '')
                .($person['linkedin_url'] ? " ({$person['linkedin_url']})" : ''),
            $people,
        ));
    }
}
