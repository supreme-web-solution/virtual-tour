<?php

namespace App\Services\Voice;

use App\Models\VoiceCallSession;
use App\Models\VoiceCampaign;
use App\Models\VoiceCampaignContact;
use App\Models\VoiceContact;
use App\Models\VoiceSetting;
use App\Models\VoiceSuppression;
use App\Models\Workspace;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;

/**
 * Runs before every call. A call is placed only when check() returns null.
 *
 * Result types:
 *  - 'block': this contact must not be called (excluded for the campaign)
 *  - 'defer': not now (outside hours, no credits, ...), try again later
 */
class VoiceComplianceGate
{
    public function __construct(
        private readonly VoiceCredits $credits,
        private readonly AiCallingAccess $access,
        private readonly ProspectTimezone $leadTimezone,
    ) {}

    /**
     * @param  int|null  $sessionId  the call being dialed, so it does not count against its own daily limit
     * @return array{type: 'block'|'defer', reason: string}|null
     */
    public function check(VoiceCampaign $campaign, VoiceCampaignContact $cc, VoiceContact $contact, ?CarbonInterface $now = null, ?int $sessionId = null): ?array
    {
        $now = $now ? Carbon::instance($now) : now();

        if (config('ai_calling.kill_switch') || ! config('ai_calling.enabled')) {
            return ['type' => 'defer', 'reason' => 'global_kill_switch'];
        }

        $settings = VoiceSetting::query()->where('workspace_id', $campaign->workspace_id)->first();
        if ($settings?->kill_switch) {
            return ['type' => 'defer', 'reason' => 'org_kill_switch'];
        }

        // An admin may have switched calling off for this account while a list was running.
        $workspace = Workspace::query()->find($campaign->workspace_id);
        if (! $workspace || ! $this->access->workspaceAllowed($workspace)) {
            return ['type' => 'defer', 'reason' => 'feature_off'];
        }

        if ($campaign->status !== 'running') {
            return ['type' => 'defer', 'reason' => 'campaign_not_running'];
        }

        // --- permanent blocks ---
        if ($contact->do_not_call) {
            return ['type' => 'block', 'reason' => 'do_not_call'];
        }

        if (VoiceSuppression::query()
            ->where('workspace_id', $campaign->workspace_id)
            ->where('phone_e164', $contact->phone_e164)
            ->exists()) {
            return ['type' => 'block', 'reason' => 'suppressed'];
        }

        if (! preg_match('/^\+[1-9]\d{6,14}$/', (string) $contact->phone_e164)) {
            return ['type' => 'block', 'reason' => 'invalid_number'];
        }

        if ($cc->attempts >= $campaign->max_attempts) {
            return ['type' => 'block', 'reason' => 'max_attempts'];
        }

        // --- temporary deferrals ---
        if (! $this->withinCallingWindow($campaign, $now, $contact)) {
            return ['type' => 'defer', 'reason' => 'outside_calling_hours'];
        }

        if (! $this->credits->unlimited((int) $campaign->workspace_id) && $this->credits->balance((int) $campaign->workspace_id) <= 0) {
            return ['type' => 'defer', 'reason' => 'insufficient_credits'];
        }

        $tz = $campaign->timezone ?: 'UTC';
        $startOfDay = $now->copy()->setTimezone($tz)->startOfDay()->utc();
        $today = VoiceCallSession::query()->countsAsCall()->where('campaign_id', $campaign->id)->where('created_at', '>=', $startOfDay)
            ->when($sessionId, fn ($q) => $q->whereKeyNot($sessionId))->count();
        if ($today >= $campaign->daily_call_limit) {
            return ['type' => 'defer', 'reason' => 'daily_limit_reached'];
        }

        return null;
    }

    /** Hours apply in the business's own local time; the campaign's zone covers unknown locations. */
    public function withinCallingWindow(VoiceCampaign $campaign, CarbonInterface $now, ?VoiceContact $contact = null): bool
    {
        $tz = $this->leadTimezone->for($contact?->prospect) ?? $this->validTimezone($campaign->timezone) ?? 'UTC';
        $local = Carbon::instance($now)->setTimezone($tz);

        $days = $campaign->calling_days ?: config('ai_calling.defaults.calling_days');
        if (! in_array($local->dayOfWeekIso, array_map('intval', $days), true)) {
            return false;
        }

        $time = $local->format('H:i');

        return $time >= $campaign->calling_hours_start && $time < $campaign->calling_hours_end;
    }

    private function validTimezone(?string $tz): ?string
    {
        return $tz && in_array($tz, \DateTimeZone::listIdentifiers(), true) ? $tz : null;
    }
}
