<?php

namespace App\Services\Voice;

use App\Enums\ActivityType;
use App\Enums\ProspectStage;
use App\Mail\VoiceFollowUpMail;
use App\Models\User;
use App\Models\VoiceCallSession;
use App\Models\Workspace;
use App\Services\Agency\CrmTimeline;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Throwable;

/**
 * What happens after a call: the result lands on the prospect's timeline, the
 * email they gave is saved, a good conversation moves them along the pipeline
 * and the owner can be emailed. Each step runs once per call.
 */
class VoiceFollowUpService
{
    private const SPOKE = ['interested', 'callback', 'not_interested', 'completed'];

    public function __construct(
        private readonly VoiceAudit $audit,
        private readonly CrmTimeline $timeline,
    ) {}

    public function run(VoiceCallSession $session): void
    {
        $this->updateProspect($session);
        $this->emailOwner($session);
    }

    /** Calls that did not connect still leave a record. */
    public function unanswered(VoiceCallSession $session): void
    {
        $this->updateProspect($session);
        $this->emailOwner($session);
    }

    private function updateProspect(VoiceCallSession $session): void
    {
        $prospect = $session->contact?->prospect;
        $outcome = (string) $session->outcome;

        if (! $prospect || $outcome === '') {
            return;
        }

        $this->once($session, 'prospect', function () use ($session, $prospect, $outcome): void {
            $spoke = in_array($outcome, self::SPOKE, true) && (int) $session->duration_seconds > 0;
            $email = in_array($outcome, ['opted_out', 'wrong_number'], true) ? null : $this->heardEmail($session);

            if ($email !== null && blank($prospect->email)) {
                $prospect->forceFill(['email' => $email, 'email_lookup_empty' => false])->save();
            }

            $user = User::query()->find($session->ownerId());

            $this->timeline->record($prospect, ActivityType::Call, $user, [
                'subject' => 'AI call: '.self::label($outcome),
                'body' => Str::limit(trim((string) $session->summary), 1500) ?: null,
                'occurred_at' => $session->ended_at ?? now(),
                'meta' => array_filter([
                    'ai_call_id' => $session->id,
                    'outcome' => $outcome,
                    'duration_seconds' => $session->duration_seconds,
                    'interest_score' => $session->interest_score,
                    'next_action' => data_get($session->analysis, 'next_action'),
                    'callback_time' => data_get($session->analysis, 'callback_time'),
                    'email' => $email,
                ], fn ($value) => $value !== null && $value !== ''),
            ]);

            if ($spoke && $outcome === 'interested'
                && in_array($prospect->fresh()->stage, [ProspectStage::New, ProspectStage::Contacted], true)) {
                $this->timeline->changeStage($prospect->fresh(), ProspectStage::Responded, $user);
            }
        });
    }

    public function emailOwner(VoiceCallSession $session): void
    {
        $outcome = (string) $session->outcome;
        $owner = User::query()->find($session->ownerId());
        $workspace = Workspace::query()->find($session->workspace_id);

        if ($outcome === '' || ! $workspace || ! $owner?->ai_call_emails || blank($owner->email)) {
            return;
        }

        $closed = in_array($outcome, ['opted_out', 'wrong_number'], true);
        $who = $session->contact?->name ?: $session->to_number;

        $this->once($session, 'owner_alert', fn () => Mail::to($owner->email)->send(new VoiceFollowUpMail(
            'AI call: '.self::label($outcome).' ('.$who.')',
            'Hi '.($owner->name ?: 'there').',',
            array_values(array_filter([
                'Business: '.$who.' ('.$session->to_number.')',
                $session->interest_score !== null ? 'Interest score: '.$session->interest_score.'/100' : null,
                $session->summary ? 'Summary: '.$session->summary : null,
                ! $closed && data_get($session->analysis, 'callback_time') ? 'Best time to call back: '.data_get($session->analysis, 'callback_time') : null,
                ! $closed && data_get($session->analysis, 'next_action') ? 'Recommended next step: '.data_get($session->analysis, 'next_action') : null,
                'Review the call: '.route('ai-calling.history'),
                'To stop these emails, turn them off on the AI Calling overview page.',
            ])),
        )));
    }

    public static function label(string $outcome): string
    {
        return match ($outcome) {
            'interested' => 'Interested',
            'callback' => 'Asked for a callback',
            'not_interested' => 'Not interested',
            'no_answer' => 'No answer',
            'voicemail' => 'Reached voicemail',
            'opted_out' => 'Asked not to be called again',
            'wrong_number' => 'Wrong number',
            'failed' => 'Did not connect',
            default => 'Call finished',
        };
    }

    private function heardEmail(VoiceCallSession $session): ?string
    {
        $email = strtolower(trim((string) data_get($session->analysis, 'email_address')));

        return filter_var($email, FILTER_VALIDATE_EMAIL) && strlen($email) <= 191 ? $email : null;
    }

    private function once(VoiceCallSession $session, string $key, callable $action): void
    {
        $done = (array) VoiceCallSession::query()->whereKey($session->id)->value('followups');

        if (isset($done[$key])) {
            return;
        }

        // Claim before acting: a lost email beats a duplicate one.
        $done[$key] = now()->toIso8601String();
        VoiceCallSession::query()->whereKey($session->id)->update(['followups' => json_encode($done)]);
        $session->setAttribute('followups', $done)->syncOriginalAttribute('followups');

        try {
            $action();
        } catch (Throwable $e) {
            Log::warning('AI call follow-up failed', ['session' => $session->id, 'action' => $key, 'error' => $e->getMessage()]);
            $this->audit->forSession($session, 'followup_failed', 'A follow-up after the call could not be completed', ['step' => $key, 'error' => mb_substr($e->getMessage(), 0, 300)], 'error');
        }
    }
}
