<?php

namespace App\Http\Controllers;

use App\Enums\AgencyMarket;
use App\Enums\Entitlement;
use App\Http\Controllers\Concerns\ResolvesCurrentWorkspace;
use App\Models\ProspectSearch;
use App\Services\Agency\Discovery\DecisionMakerDiscovery;
use App\Services\Agency\Discovery\ProspectDiscovery;
use App\Services\Billing\EntitlementService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Find the owners and managers of businesses to pitch: search a kind of
 * business in a place, review who runs each one, and add the good ones to the
 * prospect list.
 */
class DecisionMakerController extends Controller
{
    use ResolvesCurrentWorkspace;

    public function __construct(
        protected DecisionMakerDiscovery $discovery,
        protected ProspectDiscovery $businesses,
    ) {}

    public function index(Request $request, EntitlementService $entitlements): Response
    {
        [, $workspace, $role] = $this->workspaceContext($request);

        $searches = ProspectSearch::where('workspace_id', $workspace->id)
            ->where('provider', DecisionMakerDiscovery::PROVIDER)
            ->latest('id')
            ->limit(20)
            ->get();

        $selected = $request->filled('search')
            ? $searches->firstWhere('ulid', $request->string('search')->toString())
            : $searches->first();

        return Inertia::render('decision-makers/Index', [
            'searches' => $searches->map(fn (ProspectSearch $search): array => [
                'id' => $search->ulid,
                'what' => $this->businesses->keyword($search),
                'where' => $search->location,
                'status' => $search->status,
                'stage' => $search->filters['stage'] ?? 'companies',
                'results_count' => $search->results_count,
                'added_count' => $search->added_count,
                'created_at' => $search->created_at?->toIso8601String(),
            ])->values(),
            'selected' => $selected ? [
                'id' => $selected->ulid,
                'what' => $this->businesses->keyword($selected),
                'where' => $selected->location,
                'criteria' => [
                    'terms' => array_column($this->businesses->terms($selected), 'keyword'),
                    'location' => $selected->location,
                    'max_results' => (int) ($selected->filters['max_results'] ?? 20),
                    'people_per_company' => (int) ($selected->filters['people_per_company'] ?? 3),
                ],
                'status' => $selected->status,
                'stage' => $selected->filters['stage'] ?? 'companies',
                'error' => $selected->error,
                'results' => $selected->results ?? [],
                'existing' => $this->discovery->existingPlaceIds($selected),
                'completed_at' => $selected->completed_at?->toIso8601String(),
            ] : null,
            'defaults' => [
                'category' => $workspace->agencyProfile()['markets'][0] ?? 'hotels',
                'location' => implode(', ', array_filter([$workspace->agencyProfile()['city'] ?? null, $workspace->agencyProfile()['country'] ?? null])),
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
            'terms' => ['required', 'array', 'min:1', 'max:'.ProspectDiscovery::MAX_TERMS],
            'terms.*.keyword' => ['required', 'string', 'max:100', 'distinct'],
            'terms.*.category' => ['nullable', Rule::enum(AgencyMarket::class)],
            'location' => ['required', 'string', 'min:2', 'max:160'],
            'max_results' => ['required', 'integer', Rule::in(DecisionMakerDiscovery::RESULT_SIZES)],
            'people_per_company' => ['required', 'integer', Rule::in(DecisionMakerDiscovery::PEOPLE_PER_COMPANY)],
        ]);

        $search = $this->discovery->start($workspace, $user, [
            'terms' => array_values(array_map(fn (array $term): array => [
                'keyword' => trim($term['keyword']),
                'category' => $term['category'] ?? null,
            ], $data['terms'])),
            'location' => trim($data['location']),
            'max_results' => (int) $data['max_results'],
            'people_per_company' => (int) $data['people_per_company'],
        ]);

        return to_route('decision-makers.index', ['search' => $search->ulid]);
    }

    /**
     * Add chosen businesses to the prospect list.
     */
    public function add(Request $request, ProspectSearch $search): RedirectResponse
    {
        [$user, $workspace] = $this->workspaceContext($request, 'edit');
        abort_unless($search->workspace_id === $workspace->id && $search->provider === DecisionMakerDiscovery::PROVIDER, 404);

        $data = $request->validate([
            'place_ids' => ['required', 'array', 'min:1', 'max:100'],
            'place_ids.*' => ['string', 'max:255'],
        ]);

        $result = $this->discovery->add($search, $user, array_values($data['place_ids']));

        Inertia::flash('toast', [
            'type' => $result['added'] ? 'success' : 'info',
            'message' => $result['skipped']
                ? __(':added added to your prospects, :skipped already there.', $result)
                : trans_choice('{1} :count business added to your prospects.|[2,*] :count businesses added to your prospects.', $result['added'], ['count' => $result['added']]),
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
        abort_unless($search->workspace_id === $workspace->id && $search->provider === DecisionMakerDiscovery::PROVIDER, 404);

        if ($search->isPending()) {
            Inertia::flash('toast', ['type' => 'error', 'message' => __('This search is still running. You can remove it once it finishes.')]);

            return back();
        }

        $search->delete();

        return to_route('decision-makers.index');
    }
}
