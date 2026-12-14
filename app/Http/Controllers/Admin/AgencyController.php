<?php

namespace App\Http\Controllers\Admin;

use App\Enums\InvoiceStatus;
use App\Enums\ProposalStatus;
use App\Enums\WorkspaceMode;
use App\Http\Controllers\Controller;
use App\Models\AgencyWebsite;
use App\Models\Invoice;
use App\Models\Project;
use App\Models\Proposal;
use App\Models\Prospect;
use App\Models\ProspectSearch;
use App\Models\Workspace;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Inertia\Inertia;
use Inertia\Response;

/**
 * How agencies are getting on: who has started, who is selling and how long
 * it takes to earn the first client money.
 */
class AgencyController extends Controller
{
    public function __invoke(): Response
    {
        $agencies = Workspace::where('mode', WorkspaceMode::Agency)->with('owner:id,name,email')->latest('id')->paginate(25);
        $ids = $agencies->getCollection()->pluck('id');

        $count = fn (Builder $query): Collection => $query->whereIn('workspace_id', $ids)
            ->selectRaw('workspace_id, count(*) as total')->groupBy('workspace_id')->pluck('total', 'workspace_id');

        $prospects = $count(Prospect::query());
        $searches = $count(ProspectSearch::query());
        $proposals = $count(Proposal::query()->where('status', '!=', ProposalStatus::Draft));
        $won = $count(Proposal::query()->where('status', ProposalStatus::Accepted));
        $projects = $count(Project::query());
        $live = AgencyWebsite::whereIn('workspace_id', $ids)->whereNotNull('published_at')->pluck('published_at', 'workspace_id');

        return Inertia::render('admin/Agencies', [
            'agencies' => $agencies->through(fn (Workspace $workspace): array => [
                'id' => $workspace->ulid,
                'name' => $workspace->name,
                'owner' => $workspace->owner->email,
                'website_live' => $live->has($workspace->id),
                'searches' => (int) ($searches[$workspace->id] ?? 0),
                'prospects' => (int) ($prospects[$workspace->id] ?? 0),
                'proposals' => (int) ($proposals[$workspace->id] ?? 0),
                'won' => (int) ($won[$workspace->id] ?? 0),
                'projects' => (int) ($projects[$workspace->id] ?? 0),
                'created_at' => $workspace->created_at?->toIso8601String(),
            ]),
            'metrics' => $this->metrics(),
        ]);
    }

    /**
     * @return array<string, int|float|null>
     */
    protected function metrics(): array
    {
        $created = Workspace::where('mode', WorkspaceMode::Agency)->pluck('created_at', 'id');
        $agencyIds = $created->keys();
        $total = $created->count();

        $share = fn (int $part, int $whole): ?int => $whole === 0 ? null : (int) round($part / $whole * 100);
        // Median days from signing up to the first time something happened.
        $days = function (Collection $firsts) use ($created): ?float {
            $median = $firsts->map(fn (string $first, int $id): float => max(0, $created[$id]->diffInDays($first)))->median();

            return $median === null ? null : round((float) $median, 1);
        };

        $launched = AgencyWebsite::whereIn('workspace_id', $agencyIds)->whereNotNull('published_at')->pluck('published_at', 'workspace_id')->map(fn ($date): string => (string) $date);
        $paid = Invoice::whereIn('workspace_id', $agencyIds)->where('status', InvoiceStatus::Paid)
            ->selectRaw('workspace_id, min(paid_at) as first_paid')->groupBy('workspace_id')->pluck('first_paid', 'workspace_id');

        $sent = Proposal::whereIn('workspace_id', $agencyIds)->where('status', '!=', ProposalStatus::Draft)->count();
        $accepted = Proposal::whereIn('workspace_id', $agencyIds)->where('status', ProposalStatus::Accepted)->count();

        return [
            'agencies' => $total,
            'activation_rate' => $share(Prospect::whereIn('workspace_id', $agencyIds)->distinct()->count('workspace_id'), $total),
            'days_to_launch' => $days($launched),
            'prospects_saved' => Prospect::whereIn('workspace_id', $agencyIds)->count(),
            'searches' => ProspectSearch::whereIn('workspace_id', $agencyIds)->count(),
            'proposal_conversion' => $share($accepted, $sent),
            'agencies_paid' => $paid->count(),
            'days_to_first_revenue' => $days($paid),
        ];
    }
}
