<?php

namespace App\Http\Controllers;

use App\Enums\AgencyMarket;
use App\Enums\Entitlement;
use App\Http\Controllers\Concerns\ResolvesCurrentWorkspace;
use App\Models\ProspectSearch;
use App\Services\Agency\Discovery\AgentDiscovery;
use App\Services\Agency\Discovery\DecisionMakerDiscovery;
use App\Services\Agency\Discovery\ProspectDiscovery;
use App\Services\Billing\EntitlementService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Find businesses to pitch: search a category in a place, review what comes
 * back, and add the good ones to the prospect list.
 */
class DiscoveryController extends Controller
{
    use ResolvesCurrentWorkspace;

    public function __construct(protected ProspectDiscovery $discovery) {}

    public function index(Request $request, EntitlementService $entitlements): Response
    {
        [, $workspace, $role] = $this->workspaceContext($request);

        $searches = ProspectSearch::where('workspace_id', $workspace->id)
            ->whereNotIn('provider', [AgentDiscovery::PROVIDER, DecisionMakerDiscovery::PROVIDER])
            ->with('user:id,name')
            ->latest('id')
            ->limit(20)
            ->get();

        $selected = $request->filled('search')
            ? $searches->firstWhere('ulid', $request->string('search')->toString()) ?? ProspectSearch::where('workspace_id', $workspace->id)->whereNotIn('provider', [AgentDiscovery::PROVIDER, DecisionMakerDiscovery::PROVIDER])->where('ulid', $request->string('search')->toString())->first()
            : $searches->first();

        return Inertia::render('discover/Index', [
            'searches' => $searches->map(fn (ProspectSearch $search): array => [
                'id' => $search->ulid,
                'what' => $this->discovery->keyword($search),
                'where' => $search->location,
                'status' => $search->status,
                'results_count' => $search->results_count,
                'added_count' => $search->added_count,
                'user' => $search->user?->name,
                'created_at' => $search->created_at?->toIso8601String(),
            ])->values(),
            'selected' => $selected ? [
                'id' => $selected->ulid,
                'what' => $this->discovery->keyword($selected),
                'where' => $selected->location,
                'criteria' => [
                    'terms' => array_column($this->discovery->terms($selected), 'keyword'),
                    'location' => $selected->location,
                    'max_results' => (int) ($selected->filters['max_results'] ?? 20),
                    'min_rating' => $selected->filters['min_rating'] ?? null,
                    'min_reviews' => $selected->filters['min_reviews'] ?? null,
                    'website' => $selected->filters['website'] ?? 'any',
                    'radius_miles' => $selected->filters['radius_miles'] ?? null,
                    'near' => $selected->filters['near'] ?? '',
                ],
                'status' => $selected->status,
                'error' => $selected->error,
                'results' => $selected->results ?? [],
                'existing' => $this->discovery->existingPlaceIds($selected),
                'progress' => [
                    'step' => (int) ($selected->filters['step'] ?? 0),
                    'terms' => array_column($this->discovery->terms($selected), 'keyword'),
                ],
                'completed_at' => $selected->completed_at?->toIso8601String(),
            ] : null,
            'categories' => array_values(array_filter(AgencyMarket::options(), fn (array $option): bool => $option['value'] !== AgencyMarket::Other->value)),
            'defaults' => [
                'category' => $workspace->agencyProfile()['markets'][0] ?? 'hotels',
                'location' => implode(', ', array_filter([$workspace->agencyProfile()['city'], $workspace->agencyProfile()['country']])),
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
            'category' => ['nullable', 'required_without_all:keyword,terms', Rule::enum(AgencyMarket::class)],
            'keyword' => ['nullable', 'string', 'max:120'],
            'terms' => ['nullable', 'array', 'max:'.ProspectDiscovery::MAX_TERMS],
            'terms.*.keyword' => ['required', 'string', 'max:100', 'distinct'],
            'terms.*.category' => ['nullable', Rule::enum(AgencyMarket::class)],
            'location' => ['required', 'string', 'min:2', 'max:160'],
            'max_results' => ['required', 'integer', Rule::in(ProspectDiscovery::RESULT_SIZES)],
            'min_rating' => ['nullable', 'numeric', Rule::in(ProspectDiscovery::RATINGS)],
            'min_reviews' => ['nullable', 'integer', 'min:0', 'max:1000000'],
            'website' => ['required', Rule::in(ProspectDiscovery::WEBSITE_FILTERS)],
            'radius_miles' => ['nullable', 'integer', Rule::in(ProspectDiscovery::RADII)],
            'near' => ['nullable', 'string', 'max:160'],
        ]);

        $terms = array_values(array_map(fn (array $term): array => [
            'keyword' => trim($term['keyword']),
            'category' => $term['category'] ?? null,
        ], $data['terms'] ?? []));
        $categories = array_unique(array_column($terms, 'category'));

        $search = $this->discovery->start($workspace, $user, [
            // With several kinds, only a market they all share describes the search.
            'category' => $terms ? (count($categories) === 1 ? $categories[0] : null) : ($data['category'] ?? null),
            'keyword' => $terms ? $terms[0]['keyword'] : (isset($data['keyword']) ? trim($data['keyword']) : null),
            ...($terms ? ['terms' => $terms] : []),
            'location' => trim($data['location']),
            'max_results' => (int) $data['max_results'],
            'min_rating' => isset($data['min_rating']) ? (float) $data['min_rating'] : null,
            'min_reviews' => isset($data['min_reviews']) ? (int) $data['min_reviews'] : null,
            'website' => $data['website'],
            'radius_miles' => isset($data['radius_miles']) ? (int) $data['radius_miles'] : null,
            'near' => isset($data['near']) ? trim($data['near']) : null,
        ]);

        return to_route('discover.index', ['search' => $search->ulid]);
    }

    /**
     * Remove one search from the recent list. Prospects already added from it
     * stay. A search still running cannot be removed.
     */
    public function destroy(Request $request, ProspectSearch $search): RedirectResponse
    {
        [, $workspace] = $this->workspaceContext($request, 'edit');
        abort_unless($search->workspace_id === $workspace->id, 404);

        if (in_array($search->status, ['queued', 'running'], true)) {
            Inertia::flash('toast', ['type' => 'error', 'message' => __('This search is still running. You can remove it once it finishes.')]);

            return back();
        }

        $search->delete();

        return to_route('discover.index');
    }

    /**
     * Clear every finished search from the recent list.
     */
    public function clear(Request $request): RedirectResponse
    {
        [, $workspace] = $this->workspaceContext($request, 'edit');

        $count = ProspectSearch::where('workspace_id', $workspace->id)
            ->whereNotIn('provider', [AgentDiscovery::PROVIDER, DecisionMakerDiscovery::PROVIDER])
            ->whereNotIn('status', ['queued', 'running'])
            ->delete();

        Inertia::flash('toast', ['type' => 'success', 'message' => trans_choice('Removed :count search.|Removed :count searches.', $count)]);

        return to_route('discover.index');
    }

    /**
     * Add chosen results to the prospect list.
     */
    public function add(Request $request, ProspectSearch $search): RedirectResponse
    {
        [$user, $workspace] = $this->workspaceContext($request, 'edit');
        abort_unless($search->workspace_id === $workspace->id, 404);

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
}
