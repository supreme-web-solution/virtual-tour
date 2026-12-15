<?php

namespace App\Services\Voice;

use App\Jobs\PlaceVoiceCallJob;
use App\Models\VoiceCallSession;
use App\Models\VoiceCampaign;
use App\Models\VoiceCampaignContact;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

/**
 * Turns pending campaign contacts into queued calls while respecting
 * concurrency, daily limits, calling windows, credits and the kill switches.
 * It never fans out blindly: slots = max_concurrent - calls in flight.
 */
class VoiceCallScheduler
{
    private const WAIT_CACHE_PREFIX = 'ai-calling:campaign-wait:';

    public function __construct(
        private readonly VoiceComplianceGate $gate,
        private readonly VoiceAudit $audit,
        private readonly VoiceNumberPicker $numbers,
    ) {}

    /** @return array{queued: int, blocked: int, deferred: int} */
    public function dispatchDue(): array
    {
        $stats = ['queued' => 0, 'blocked' => 0, 'deferred' => 0];

        $this->reapStaleSessions();

        VoiceCampaign::query()
            ->where('status', 'running')
            ->where(fn ($q) => $q->whereNull('starts_at')->orWhere('starts_at', '<=', now()))
            ->with(['agent', 'phoneNumber'])
            ->each(function (VoiceCampaign $campaign) use (&$stats) {
                $r = $this->dispatchForCampaign($campaign);
                app(VoiceCampaignService::class)->completeIfDone($campaign);
                foreach ($r as $k => $v) {
                    $stats[$k] += $v;
                }
            });

        return $stats;
    }

    /**
     * A lost webhook must not hold a concurrency slot forever: fail sessions
     * stuck in flight well past any campaign's maximum call length.
     */
    public function reapStaleSessions(): int
    {
        $stale = VoiceCallSession::query()
            ->with(['campaignContact', 'campaign'])
            ->whereIn('status', VoiceCallSession::ACTIVE_STATUSES)
            ->where('updated_at', '<', now()->subMinutes(30))
            ->get();

        foreach ($stale as $session) {
            // Never reached the provider (queue was down): the contact was not called, so no attempt is used.
            $neverDialed = $session->status === 'queued' && ! $session->provider_call_id;

            $session->forceFill([
                'status' => 'failed',
                'outcome' => 'failed',
                'error' => $neverDialed ? 'never_dispatched' : 'no_provider_event',
                'ended_at' => now(),
            ])->save();

            $cc = $session->campaignContact;
            if (! $cc || ! in_array($cc->status, ['queued', 'calling'], true)) {
                continue;
            }

            $attempts = $neverDialed ? $cc->attempts : $cc->attempts + 1;
            $retry = $session->campaign && $attempts < $session->campaign->max_attempts;
            app(VoiceAudit::class)->forSession($session, 'stale_call_recovered', $neverDialed ? 'Queued call never reached the provider; contact returned to the queue' : 'No result received for a call; marked failed', ['retry' => $retry], 'warning');
            $cc->forceFill([
                'attempts' => $attempts,
                'status' => $retry ? 'pending' : 'failed',
                'last_outcome' => 'failed',
                'next_attempt_at' => $retry ? now()->addMinutes((int) ($neverDialed ? 1 : $session->campaign->retry_interval_minutes)) : null,
            ])->save();
        }

        return $stale->count();
    }

    /** Calls in flight for an organization (null = across the whole platform). */
    private function inFlight(?int $workspaceId = null): int
    {
        return VoiceCallSession::query()
            ->when($workspaceId, fn ($q) => $q->where('workspace_id', $workspaceId))
            ->whereIn('status', VoiceCallSession::ACTIVE_STATUSES)
            ->count();
    }

    /** @return array{queued: int, blocked: int, deferred: int} */
    public function dispatchForCampaign(VoiceCampaign $campaign): array
    {
        $stats = ['queued' => 0, 'blocked' => 0, 'deferred' => 0];

        if (! $campaign->agent || $campaign->agent->status !== 'published') {
            $this->reportWait($campaign, 0, 'agent_unavailable');

            return $stats;
        }

        if (! $this->numbers->ready($campaign)) {
            $this->reportWait($campaign, 0, 'number_unavailable');

            return $stats;
        }

        $inFlight = VoiceCallSession::query()
            ->where('campaign_id', $campaign->id)
            ->whereIn('status', VoiceCallSession::ACTIVE_STATUSES)
            ->count();

        // Slots are limited by the campaign, the organization and the provider account (Zernio caps concurrent calls per team).
        $slots = min(
            $campaign->max_concurrent - $inFlight,
            (int) config('ai_calling.org_max_concurrent') - $this->inFlight((int) $campaign->workspace_id),
            (int) config('ai_calling.provider_max_concurrent') - $this->inFlight(),
            (int) config('ai_calling.scheduler_batch_size'),
        );
        if ($slots <= 0) {
            return $stats;
        }

        $candidates = VoiceCampaignContact::query()
            ->where('campaign_id', $campaign->id)
            ->where('status', 'pending')
            ->where(fn ($q) => $q->whereNull('next_attempt_at')->orWhere('next_attempt_at', '<=', now()))
            ->with('contact.prospect')
            ->orderBy('id')
            ->limit($slots * 5)
            ->get();

        $waitReason = null;

        foreach ($candidates as $cc) {
            if ($stats['queued'] >= $slots) {
                break;
            }

            $contact = $cc->contact;
            if (! $contact) {
                continue;
            }

            $verdict = $this->gate->check($campaign, $cc, $contact);

            if ($verdict && $verdict['type'] === 'block') {
                $cc->forceFill(['status' => 'excluded', 'skip_reason' => $verdict['reason']])->save();
                $stats['blocked']++;
                Log::channel('ai_calling')->info('Contact excluded by compliance gate', [
                    'org' => $campaign->workspace_id, 'campaign' => $campaign->id, 'contact' => $contact->id, 'reason' => $verdict['reason'],
                ]);

                continue;
            }

            if ($verdict) {
                $stats['deferred']++;
                $waitReason = $verdict['reason'];
                // Campaign-wide conditions (limits, credits, kill switch) will not change per contact.
                if (in_array($verdict['reason'], ['global_kill_switch', 'org_kill_switch', 'feature_off', 'insufficient_credits', 'daily_limit_reached', 'campaign_not_running'], true)) {
                    break;
                }

                // It is night where this business is: step aside so prospects in other time zones get their turn.
                if ($verdict['reason'] === 'outside_calling_hours') {
                    $cc->forceFill(['next_attempt_at' => now()->addMinutes(15)])->save();
                }

                continue;
            }

            // Shared numbers have daily limits: when every one is used up for today, the calls wait for tomorrow.
            $number = $this->numbers->forCall($campaign, $contact->phone_e164);
            if (! $number) {
                $stats['deferred']++;
                $waitReason = 'number_daily_limit_reached';

                break;
            }

            $attempt = $cc->attempts + 1;
            // A call cancelled before it was dialed (campaign paused or stopped, a stop switch...) has
            // used up its key without using up the attempt, so the next one takes a new key.
            $cancelled = VoiceCallSession::query()->where('campaign_contact_id', $cc->id)->where('attempt_number', $attempt)
                ->whereNull('provider_call_id')->whereIn('status', ['skipped', 'failed'])->count();
            $session = VoiceCallSession::query()->firstOrCreate(
                ['idempotency_key' => "vcc{$cc->id}-a{$attempt}".($cancelled ? "-r{$cancelled}" : '')],
                [
                    'workspace_id' => $campaign->workspace_id,
                    'campaign_id' => $campaign->id,
                    'campaign_contact_id' => $cc->id,
                    'contact_id' => $contact->id,
                    'agent_id' => $campaign->agent_id,
                    'agent_version' => $campaign->agent->version,
                    'provider' => 'retell',
                    'from_number' => $number->e164,
                    'to_number' => $contact->phone_e164,
                    'status' => 'queued',
                    'attempt_number' => $attempt,
                    'scheduled_at' => now(),
                ],
            );

            if (! $session->wasRecentlyCreated) {
                continue;
            }

            $cc->forceFill(['status' => 'queued'])->save();
            PlaceVoiceCallJob::dispatch($session->id);
            $stats['queued']++;
        }

        $this->reportWait($campaign, $stats['queued'], $waitReason);

        return $stats;
    }

    /**
     * Writes one activity entry when a running campaign starts waiting and one when calls go out again,
     * so nobody has to guess why a "Running" campaign is quiet. Repeats of the same wait are not logged.
     */
    private function reportWait(VoiceCampaign $campaign, int $queued, ?string $reason): void
    {
        $key = self::WAIT_CACHE_PREFIX.$campaign->id;
        $waitingFor = Cache::get($key);

        if ($reason === null || $queued > 0) {
            if ($waitingFor !== null) {
                Cache::forget($key);
            }

            if ($waitingFor !== null && $queued > 0) {
                $this->audit->system((int) $campaign->workspace_id, 'campaign_resumed', 'Calls are going out again.', 'voice_campaign', $campaign->id, [], 'info');
            }

            return;
        }

        if ($waitingFor === $reason) {
            return;
        }

        Cache::forever($key, $reason);
        [$summary, $severity] = $this->describeWait($campaign, $reason);
        $this->audit->system((int) $campaign->workspace_id, 'campaign_waiting', $summary, 'voice_campaign', $campaign->id, ['reason' => $reason], $severity);
    }

    /** @return array{0: string, 1: 'info'|'warning'} */
    private function describeWait(VoiceCampaign $campaign, string $reason): array
    {
        $hours = $campaign->calling_hours_start.'–'.$campaign->calling_hours_end;

        return match ($reason) {
            'outside_calling_hours' => [
                "Waiting for calling hours. The prospects still to call are outside {$hours} where they are, so no call goes out yet. Each prospect's own time zone is used, or the campaign's when it is unknown. Calls resume on their own.",
                'info',
            ],
            'daily_limit_reached' => [
                "Waiting: today's limit of {$campaign->daily_call_limit} calls is reached. Calls resume after midnight in ".($campaign->timezone ?: 'UTC').'.',
                'info',
            ],
            'number_daily_limit_reached' => ['Waiting: the shared calling numbers have reached their daily call limit. Calls resume tomorrow.', 'info'],
            'insufficient_credits' => ['Waiting: no AI Calling credits left. Calls resume once credits are added.', 'warning'],
            'global_kill_switch', 'org_kill_switch', 'feature_off' => ['Waiting: calling is switched off for now. Calls resume when it is turned back on.', 'warning'],
            'agent_unavailable' => ['Waiting: the voice agent for this campaign is no longer available, so no calls go out. Stop the campaign and restart it with a live agent.', 'warning'],
            'number_unavailable' => ['Waiting: the phone number for this campaign is no longer active, so no calls go out. Stop the campaign and restart it with an active number.', 'warning'],
            default => ['Waiting before the next call.', 'info'],
        };
    }
}
