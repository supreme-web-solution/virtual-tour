<?php

namespace App\Http\Controllers;

use App\Enums\ActivityType;
use App\Enums\OutreachChannel;
use App\Http\Controllers\Concerns\ResolvesCurrentWorkspace;
use App\Models\Client;
use App\Models\CrmActivity;
use App\Models\Prospect;
use App\Services\Agency\CrmTimeline;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

/**
 * Notes, calls, meetings and messages logged by hand on a timeline.
 */
class CrmActivityController extends Controller
{
    use ResolvesCurrentWorkspace;

    public function __construct(protected CrmTimeline $timeline) {}

    public function storeForProspect(Request $request, Prospect $prospect): RedirectResponse
    {
        return $this->store($request, $prospect);
    }

    public function storeForClient(Request $request, Client $client): RedirectResponse
    {
        return $this->store($request, $client);
    }

    /**
     * Your own entries can be removed, and managers can remove any note.
     * Stage changes, sent emails and wins stay as a record.
     */
    public function destroy(Request $request, CrmActivity $activity): RedirectResponse
    {
        [$user, $workspace, $role] = $this->workspaceContext($request, 'edit');
        abort_unless($activity->workspace_id === $workspace->id, 404);
        abort_unless(in_array($activity->type, ActivityType::loggable(), true), 403);
        abort_unless($activity->user_id === $user->id || $role->canManage(), 403);

        $activity->delete();

        return back();
    }

    protected function store(Request $request, Prospect|Client $subject): RedirectResponse
    {
        [$user, $workspace] = $this->workspaceContext($request, 'edit');
        abort_unless($subject->workspace_id === $workspace->id, 404);

        $data = $request->validate([
            'type' => ['required', Rule::in(array_map(fn (ActivityType $type): string => $type->value, ActivityType::loggable()))],
            'channel' => ['nullable', 'required_if:type,message', Rule::enum(OutreachChannel::class)],
            'subject' => ['nullable', 'string', 'max:200'],
            'body' => ['required_if:type,note', 'nullable', 'string', 'max:10000'],
            'occurred_at' => ['nullable', 'date', 'before_or_equal:'.now()->addDay()->toDateString()],
        ]);

        $type = ActivityType::from($data['type']);

        $this->timeline->record($subject, $type, $user, [
            'channel' => $type === ActivityType::Message ? $data['channel'] : null,
            'subject' => $data['subject'] ?? null,
            'body' => $data['body'] ?? null,
            'occurred_at' => isset($data['occurred_at']) ? Carbon::parse($data['occurred_at']) : now(),
        ]);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Added to the timeline.')]);

        return back();
    }
}
