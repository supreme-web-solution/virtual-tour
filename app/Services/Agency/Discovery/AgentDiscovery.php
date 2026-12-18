<?php

namespace App\Services\Agency\Discovery;

use App\Enums\Entitlement;
use App\Enums\ProspectSource;
use App\Enums\ProspectStage;
use App\Jobs\Agency\RunAgentSearch;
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
 * Real estate agent discovery: start a search (within the plan's monthly
 * search allowance), run it in the background, and add the chosen agents as
 * prospects.
 */
class AgentDiscovery
{
    public const PROVIDER = 'mindcase-agents';

    public const RESULT_SIZES = [20, 50, 100];

    /** Which agents to keep: everyone, or only those with a way to reach them. */
    public const CONTACT_FILTERS = ['any', 'email', 'phone'];

    public function __construct(
        protected AgentFinder $finder,
        protected EntitlementService $entitlements,
        protected ProspectImporter $importer,
    ) {}

    public function isAvailable(): bool
    {
        return $this->finder->isConfigured();
    }

    /**
     * @param  array{location: string, max_results: int, contact: string}  $criteria
     *
     * @throws ValidationException
     */
    public function start(Workspace $workspace, User $user, array $criteria): ProspectSearch
    {
        if (! $this->isAvailable()) {
            throw ValidationException::withMessages(['location' => __('Agent search is not set up yet.')]);
        }

        $this->entitlements->ensureCanAdd($workspace->id, Entitlement::ProspectSearchesPerMonth);

        $search = new ProspectSearch([
            'category' => 'real_estate',
            'keyword' => 'real estate agents',
            'location' => $criteria['location'],
            'filters' => ['max_results' => $criteria['max_results'], 'contact' => $criteria['contact']],
            'provider' => self::PROVIDER,
            'status' => ProspectSearch::QUEUED,
        ]);
        $search->workspace_id = $workspace->id;
        $search->user_id = $user->id;
        $search->save();

        try {
            RunAgentSearch::dispatch($search);
        } catch (Throwable $exception) {
            report($exception);
            $this->fail($search, __('The search could not be started. Please try again in a moment.'));
        }

        return $search;
    }

    /**
     * Start the search with the provider, or check on it. Returns true while
     * there is still work to do, so the job can come back later.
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
                : $this->finder->start($search->location, (int) ($filters['max_results'] ?? 20));
        } catch (RequestException $exception) {
            if ($exception->response->clientError() && $exception->response->status() !== 429) {
                report($exception);
                $this->fail($search, $exception->response->status() === 422
                    ? __('The search was rejected. Try a city or ZIP code.')
                    : __('Agent search is unavailable right now. Please try again later.'));

                return false;
            }

            throw $exception;
        }

        if ($result->status === AgentResult::FAILED) {
            if ($result->detail) {
                logger()->warning('Agent search failed', ['search' => $search->ulid, 'detail' => $result->detail]);
            }

            $this->fail($search, $result->error ?? __('The search could not be completed. Please try again.'));

            return false;
        }

        if ($result->status === AgentResult::RUNNING) {
            $search->forceFill(['status' => ProspectSearch::RUNNING, 'provider_job_id' => $result->jobId ?? $search->provider_job_id])->save();

            return true;
        }

        $kept = array_values(array_filter($result->agents, fn (array $agent): bool => $this->matches($agent, $filters['contact'] ?? 'any')));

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
     * Add chosen agents as prospects. Agents already in the list are skipped.
     *
     * @param  list<string>  $ids
     * @return array{added: int, skipped: int}
     */
    public function add(ProspectSearch $search, User $user, array $ids): array
    {
        $workspace = $search->workspace;
        $existing = $this->existingIds($search);
        $added = $skipped = 0;

        foreach ($search->results ?? [] as $agent) {
            if (! in_array($agent['place_id'], $ids, true)) {
                continue;
            }

            $data = [
                'name' => Str::limit((string) $agent['name'], 160, ''),
                'category' => 'real_estate',
                'contact_name' => Str::limit((string) $agent['name'], 160, ''),
                'phone' => $agent['phone'] ? Str::limit((string) $agent['phone'], 40, '') : null,
                'email' => $agent['email'] ? Str::limit((string) $agent['email'], 255, '') : null,
                'website' => $agent['website'] ? Str::limit((string) $agent['website'], 255, '') : null,
                'address' => ($agent['address'] ?? $agent['brokerage']) ? Str::limit((string) ($agent['address'] ?? $agent['brokerage']), 255, '') : null,
                'city' => $agent['city'] ? Str::limit((string) $agent['city'], 80, '') : null,
                'country' => 'United States',
                'maps_url' => $agent['profile_url'] ? Str::limit((string) $agent['profile_url'], 2000, '') : null,
                'rating' => $agent['rating'],
                'reviews_count' => $agent['reviews_count'],
                'notes' => $this->notes($agent),
            ];

            if (in_array($agent['place_id'], $existing, true) || $this->importer->alreadyListed($workspace, $data)) {
                $skipped++;

                continue;
            }

            $prospect = new Prospect([...$data, 'stage' => ProspectStage::New]);
            $prospect->forceFill([
                'workspace_id' => $workspace->id,
                'source' => ProspectSource::Discovery,
                'source_ref' => 'agent:'.$agent['place_id'],
                'retrieved_at' => $search->completed_at ?? now(),
                'assigned_to' => $user->id,
            ])->save();

            $existing[] = $agent['place_id'];
            $added++;
        }

        $search->increment('added_count', $added);

        return ['added' => $added, 'skipped' => $skipped];
    }

    /**
     * Agent ids from this search that are already prospects.
     *
     * @return list<string>
     */
    public function existingIds(ProspectSearch $search): array
    {
        $ids = array_column($search->results ?? [], 'place_id');

        if ($ids === []) {
            return [];
        }

        return array_values(array_map(
            fn ($ref): string => Str::after((string) $ref, 'agent:'),
            Prospect::where('workspace_id', $search->workspace_id)
                ->where('source', ProspectSource::Discovery)
                ->whereIn('source_ref', array_map(fn (string $id): string => 'agent:'.$id, $ids))
                ->pluck('source_ref')
                ->all(),
        ));
    }

    /**
     * @param  array<string, mixed>  $agent
     */
    protected function matches(array $agent, string $contact): bool
    {
        return match ($contact) {
            'email' => filled($agent['email'] ?? null),
            'phone' => filled($agent['phone'] ?? null),
            default => true,
        };
    }

    /**
     * What the agent's listing says, kept on the prospect for the pitch.
     *
     * @param  array<string, mixed>  $agent
     */
    protected function notes(array $agent): string
    {
        return implode("\n", array_filter([
            'Real estate agent'.($agent['title'] ? ", {$agent['title']}" : '').($agent['brokerage'] ? " at {$agent['brokerage']}" : '').($agent['team'] ? " ({$agent['team']})" : ''),
            $agent['sales_last_year'] !== null ? "Sales in the last 12 months: {$agent['sales_last_year']}" : null,
            $agent['service_areas'] ? "Serves: {$agent['service_areas']}" : null,
        ]));
    }
}
