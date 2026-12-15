<?php

namespace App\Http\Controllers\AiCalling;

use App\Http\Controllers\Controller;
use App\Models\VoiceAgent;
use App\Models\VoicePhoneNumber;
use App\Models\Workspace;
use App\Services\Voice\VoiceAudit;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Inertia\Inertia;

/** What the AI Calling screens share. */
abstract class AiCallingController extends Controller
{
    /** How many rows each list shows at a time, so pages stay quick however much there is. */
    public const PER_PAGE = ['agents' => 12, 'campaigns' => 10, 'history' => 25, 'ledger' => 20, 'activity' => 30];

    /** @param array<string, mixed> $meta */
    protected function audit(Workspace $workspace, string $action, string $summary, ?string $entityType = null, ?int $entityId = null, array $meta = [], string $severity = 'info'): void
    {
        app(VoiceAudit::class)->user(request()->user(), $workspace->id, $action, $summary, $entityType, $entityId, $meta, $severity);
    }

    protected function toast(string $message, string $type = 'success'): void
    {
        Inertia::flash('toast', ['type' => $type, 'message' => $message]);
    }

    /** Buying numbers and releasing the emergency stop are for workspace owners and admins. */
    protected function canManage(Workspace $workspace): bool
    {
        return (bool) request()->user()?->roleIn($workspace)?->canManage();
    }

    /**
     * This workspace's agents, without the deleted ones.
     *
     * @return Builder<VoiceAgent>
     */
    protected function agentQuery(Workspace $workspace): Builder
    {
        return VoiceAgent::query()->where('workspace_id', $workspace->id)->where('status', '!=', VoiceAgent::STATUS_DELETED);
    }

    /** @return Collection<int, VoicePhoneNumber> */
    protected function activeNumbers(Workspace $workspace): Collection
    {
        return VoicePhoneNumber::query()->availableTo($workspace->id)->where('status', 'active')->get(['id', 'e164', 'label']);
    }
}
