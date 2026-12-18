<?php

namespace App\Http\Controllers;

use App\Enums\Entitlement;
use App\Http\Controllers\Concerns\ResolvesCurrentWorkspace;
use App\Models\ProspectSearch;
use App\Services\Agency\Discovery\AgentDiscovery;
use App\Services\Billing\EntitlementService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Find real estate agents to pitch: search a city, review the agents who come
 * back, and add the good ones to the prospect list.
 */
class AgentFinderController extends Controller
{
    use ResolvesCurrentWorkspace;

    public function __construct(protected AgentDiscovery $discovery) {}

    public function index(Request $request, EntitlementService $entitlements): Response
    {
        [, $workspace, $role] = $this->workspaceContext($request);

        $searches = ProspectSearch::where('workspace_id', $workspace->id)
            ->where('provider', AgentDiscovery::PROVIDER)
            ->latest('id')
            ->limit(20)
            ->get();

        $selected = $request->filled('search')
            ? $searches->firstWhere('ulid', $request->string('search')->toString())
            : $searches->first();

        return Inertia::render('agent-finder/Index', [
            'searches' => $searches->map(fn (ProspectSearch $search): array => [
                'id' => $search->ulid,
                'where' => $search->location,
                'status' => $search->status,
                'results_count' => $search->results_count,
                'added_count' => $search->added_count,
                'created_at' => $search->created_at?->toIso8601String(),
            ])->values(),
            'selected' => $selected ? [
                'id' => $selected->ulid,
                'where' => $selected->location,
                'criteria' => [
                    'location' => $selected->location,
                    'max_results' => (int) ($selected->filters['max_results'] ?? 20),
                    'contact' => $selected->filters['contact'] ?? 'any',
                ],
                'status' => $selected->status,
                'error' => $selected->error,
                'results' => $selected->results ?? [],
                'existing' => $this->discovery->existingIds($selected),
                'completed_at' => $selected->completed_at?->toIso8601String(),
            ] : null,
            'defaults' => [
                'location' => implode(', ', array_filter([$workspace->agencyProfile()['city'] ?? null])),
            ],
            'allowance' => [
                'limit' => $entitlements->limit($workspace->id, Entitlement::ProspectSearchesPerMonth),
                'used' => $entitlements->usage($workspace->id, Entitlement::ProspectSearchesPerMonth),
            ],
            'available' => $this->discovery->isAvailable(),
            'canEdit' => $role->canEdit(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        [$user, $workspace] = $this->workspaceContext($request, 'edit');

        $data = $request->validate([
            'location' => ['required', 'string', 'min:2', 'max:160'],
            'max_results' => ['required', 'integer', Rule::in(AgentDiscovery::RESULT_SIZES)],
            'contact' => ['required', Rule::in(AgentDiscovery::CONTACT_FILTERS)],
        ]);

        $search = $this->discovery->start($workspace, $user, [
            'location' => trim($data['location']),
            'max_results' => (int) $data['max_results'],
            'contact' => $data['contact'],
        ]);

        return to_route('agent-finder.index', ['search' => $search->ulid]);
    }

    /**
     * Add chosen agents to the prospect list.
     */
    public function add(Request $request, ProspectSearch $search): RedirectResponse
    {
        [$user, $workspace] = $this->workspaceContext($request, 'edit');
        abort_unless($search->workspace_id === $workspace->id && $search->provider === AgentDiscovery::PROVIDER, 404);

        $data = $request->validate([
            'ids' => ['required', 'array', 'min:1', 'max:100'],
            'ids.*' => ['string', 'max:255'],
        ]);

        $result = $this->discovery->add($search, $user, array_values($data['ids']));

        Inertia::flash('toast', [
            'type' => $result['added'] ? 'success' : 'info',
            'message' => $result['skipped']
                ? __(':added added to your prospects, :skipped already there.', $result)
                : trans_choice('{1} :count agent added to your prospects.|[2,*] :count agents added to your prospects.', $result['added'], ['count' => $result['added']]),
        ]);

        return back();
    }

    /**
     * Remove a finished search from the recent list. Prospects already added
     * from it stay.
     */
    public function destroy(Request $request, ProspectSearch $search): RedirectResponse
    {
        [, $workspace] = $this->workspaceContext($request, 'edit');
        abort_unless($search->workspace_id === $workspace->id && $search->provider === AgentDiscovery::PROVIDER, 404);

        if ($search->isPending()) {
            Inertia::flash('toast', ['type' => 'error', 'message' => __('This search is still running. You can remove it once it finishes.')]);

            return back();
        }

        $search->delete();

        return to_route('agent-finder.index');
    }
}
