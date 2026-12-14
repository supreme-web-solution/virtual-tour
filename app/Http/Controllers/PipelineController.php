<?php

namespace App\Http\Controllers;

use App\Enums\AgencyMarket;
use App\Enums\ProspectStage;
use App\Http\Controllers\Concerns\ResolvesCurrentWorkspace;
use App\Models\Prospect;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The sales pipeline as a board: one column per stage, cards dragged
 * between them.
 */
class PipelineController extends Controller
{
    use ResolvesCurrentWorkspace;

    /** Cards shown per column; the rest are counted. */
    public const PER_COLUMN = 50;

    public function index(Request $request): Response
    {
        [$user, $workspace, $role] = $this->workspaceContext($request);
        $assigned = $request->string('assigned')->toString();

        $scoped = fn (): Builder => Prospect::query()
            ->where('workspace_id', $workspace->id)
            ->when($assigned === 'me', fn (Builder $query) => $query->where('assigned_to', $user->id))
            ->when(ctype_digit($assigned), fn (Builder $query) => $query->where('assigned_to', (int) $assigned));

        $totals = $scoped()
            ->select('stage', DB::raw('count(*) as total'), DB::raw('coalesce(sum(deal_value_cents), 0) as value'))
            ->groupBy('stage')
            ->get()
            ->keyBy(fn (Prospect $row): string => $row->stage->value);

        $columns = array_map(function (ProspectStage $stage) use ($scoped, $totals): array {
            $total = $totals->get($stage->value);

            return [
                'stage' => $stage->value,
                'label' => $stage->label(),
                'total' => (int) ($total?->getAttribute('total') ?? 0),
                'value_cents' => (int) ($total?->getAttribute('value') ?? 0),
                'cards' => $scoped()->where('stage', $stage)
                    ->with('assignee:id,name')
                    ->orderByRaw('last_contacted_at is null')
                    ->latest('updated_at')
                    ->limit(self::PER_COLUMN)
                    ->get()
                    ->map(fn (Prospect $prospect): array => [
                        'id' => $prospect->ulid,
                        'name' => $prospect->name,
                        'category' => $prospect->category ? AgencyMarket::tryFrom($prospect->category)?->label() : null,
                        'city' => $prospect->city,
                        'deal_value_cents' => $prospect->deal_value_cents,
                        'assignee' => $prospect->assignee?->name,
                        'last_contacted_at' => $prospect->last_contacted_at?->toIso8601String(),
                    ])->values(),
            ];
        }, ProspectStage::cases());

        return Inertia::render('prospects/Pipeline', [
            'columns' => $columns,
            'assigned' => $assigned,
            'members' => $this->memberOptions($workspace),
            'currency' => $workspace->agencyProfile()['currency'],
            'canEdit' => $role->canEdit(),
        ]);
    }
}
