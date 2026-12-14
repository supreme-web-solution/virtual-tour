<?php

namespace App\Http\Controllers;

use App\Enums\AgencyMarket;
use App\Enums\Entitlement;
use App\Http\Controllers\Concerns\ResolvesCurrentWorkspace;
use App\Models\ProspectSearch;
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
            ->with('user:id,name')
            ->latest('id')
            ->limit(20)
            ->get();

        $selected = $request->filled('search')
            ? $searches->firstWhere('ulid', $request->string('search')->toString()) ?? ProspectSearch::where('workspace_id', $workspace->id)->where('ulid', $request->string('search')->toString())->first()
            : $searches->first();

        return Inertia::render('discover/Index', [
            'searches' => $searches->map(fn (ProspectSearch $search): array => [
                'id' => $search->ulid,
                'label' => $this->discovery->queryText($search),
                'status' => $search->status,
                'results_count' => $search->results_count,
                'added_count' => $search->added_count,
                'user' => $search->user?->name,
                'created_at' => $search->created_at?->toIso8601String(),
            ])->values(),
            'selected' => $selected ? [
                'id' => $selected->ulid,
                'label' => $this->discovery->queryText($selected),
                'status' => $selected->status,
                'error' => $selected->error,
                'results' => $selected->results ?? [],
                'existing' => $this->discovery->existingPlaceIds($selected),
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
            'category' => ['nullable', 'required_without:keyword', Rule::enum(AgencyMarket::class)],
            'keyword' => ['nullable', 'string', 'max:120'],
            'location' => ['required', 'string', 'min:2', 'max:160'],
            'max_results' => ['required', 'integer', Rule::in(ProspectDiscovery::RESULT_SIZES)],
            'min_rating' => ['nullable', 'numeric', Rule::in(ProspectDiscovery::RATINGS)],
            'min_reviews' => ['nullable', 'integer', 'min:0', 'max:1000000'],
            'website' => ['required', Rule::in(ProspectDiscovery::WEBSITE_FILTERS)],
        ]);

        $search = $this->discovery->start($workspace, $user, [
            'category' => $data['category'] ?? null,
            'keyword' => isset($data['keyword']) ? trim($data['keyword']) : null,
            'location' => trim($data['location']),
            'max_results' => (int) $data['max_results'],
            'min_rating' => isset($data['min_rating']) ? (float) $data['min_rating'] : null,
            'min_reviews' => isset($data['min_reviews']) ? (int) $data['min_reviews'] : null,
            'website' => $data['website'],
        ]);

        return to_route('discover.index', ['search' => $search->ulid]);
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
