<?php

namespace App\Http\Controllers\AiCalling;

use App\Models\VoiceCallSession;
use App\Models\VoiceCampaign;
use App\Models\VoicePhoneNumber;
use App\Models\VoiceSetting;
use App\Models\Workspace;
use App\Services\Voice\VoiceCredits;
use App\Services\Voice\VoiceProspectSource;
use App\Services\Voice\VoiceProviderInterface;
use App\Services\Voice\ZernioVoiceClient;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class OverviewController extends AiCallingController
{
    public function index(Request $request, Workspace $currentWorkspace, VoiceCredits $credits, VoiceProviderInterface $provider, ZernioVoiceClient $zernio, VoiceProspectSource $prospects): Response
    {
        $sessions = VoiceCallSession::query()->where('workspace_id', $currentWorkspace->id);
        $settings = VoiceSetting::query()->where('workspace_id', $currentWorkspace->id)->first();

        return Inertia::render('ai-calling/Index', [
            'usage' => $credits->summary($currentWorkspace->id),
            'kill_switch' => $settings?->kill_switch || config('ai_calling.kill_switch'),
            'recording_enabled' => (bool) $settings?->recording_enabled,
            'call_emails' => (bool) $request->user()->ai_call_emails,
            'stats' => [
                'attempted' => (clone $sessions)->countsAsCall()->count(),
                'answered' => (clone $sessions)->where('duration_seconds', '>', 0)->count(),
                'interested' => (clone $sessions)->where('outcome', 'interested')->count(),
                'previews_sent' => (clone $sessions)->whereNotNull('followups->preview_sent')->count(),
                'opt_outs' => (clone $sessions)->where('outcome', 'opted_out')->count(),
                'in_progress' => (clone $sessions)->whereIn('status', VoiceCallSession::ACTIVE_STATUSES)->count(),
            ],
            'setup' => [
                'ready' => $provider->configured() && $zernio->configured(),
                // The platform supplies the numbers: the workspace has nothing to set up.
                'numbers_provided' => (bool) config('ai_calling.numbers.shared_mode'),
                'campaigns' => VoiceCampaign::query()->where('workspace_id', $currentWorkspace->id)->count(),
                'numbers' => VoicePhoneNumber::query()->availableTo($currentWorkspace->id)->where('status', 'active')->count(),
                'agents' => $this->agentQuery($currentWorkspace)->where('status', 'published')->count(),
                'credits' => $credits->unlimited($currentWorkspace->id) || $credits->balance($currentWorkspace->id) > 0,
            ],
            'prospects' => $prospects->counts($currentWorkspace),
            'numbers' => VoicePhoneNumber::query()->availableTo($currentWorkspace->id)->latest()->get(['id', 'e164', 'label', 'status', 'forward_to', 'shared']),
            'can_manage' => $this->canManage($currentWorkspace),
        ]);
    }

    public function toggleRecording(Request $request, Workspace $currentWorkspace): RedirectResponse
    {
        abort_unless($this->canManage($currentWorkspace), 403);

        $on = $request->boolean('on');
        VoiceSetting::query()->updateOrCreate(['workspace_id' => $currentWorkspace->id], ['recording_enabled' => $on]);
        $this->audit($currentWorkspace, $on ? 'recording_enabled' : 'recording_disabled', $on ? 'Call recording turned ON' : 'Call recording turned OFF', null, null, [], $on ? 'warning' : 'info');

        $this->toast($on
            ? 'Call recording is on. Publish your agents again to apply it. Tell people they are recorded where the law requires it.'
            : 'Call recording is off. Publish your agents again to apply it.');

        return back();
    }

    /** Emails after calls are each person's own choice, and off until they turn them on. */
    public function toggleCallEmails(Request $request, Workspace $currentWorkspace): RedirectResponse
    {
        $on = $request->boolean('on');
        $request->user()->forceFill(['ai_call_emails' => $on])->save();
        $this->audit($currentWorkspace, $on ? 'call_emails_enabled' : 'call_emails_disabled', $on ? 'Turned on emails after calls' : 'Turned off emails after calls');

        $this->toast($on ? 'You will get an email after every call.' : 'Emails after calls are off.');

        return back();
    }

    /** Anyone in the workspace can stop calling; only owners and admins can start it again. */
    public function toggleKillSwitch(Request $request, Workspace $currentWorkspace): RedirectResponse
    {
        $on = $request->boolean('on');
        abort_unless($on || $this->canManage($currentWorkspace), 403);

        VoiceSetting::query()->updateOrCreate(['workspace_id' => $currentWorkspace->id], ['kill_switch' => $on]);
        $this->audit($currentWorkspace, $on ? 'kill_switch_on' : 'kill_switch_off', $on ? 'EMERGENCY STOP activated: all AI calling halted' : 'Emergency stop released', null, null, [], $on ? 'warning' : 'info');

        $this->toast($on ? 'Emergency stop is on. No calls will be placed.' : 'Emergency stop released.', $on ? 'warning' : 'success');

        return back();
    }
}
