<?php

namespace App\Services\Voice;

use App\Models\VoiceCallSession;
use App\Models\VoiceCampaign;
use App\Models\VoicePhoneNumber;

/**
 * Decides which number a call goes out from. A campaign calls from its own number, unless the
 * platform admin has turned on shared numbers: then calls go out from the shared numbers, spread
 * across them and kept within each number's daily call limit.
 */
class VoiceNumberPicker
{
    public function shared(): bool
    {
        return (bool) config('ai_calling.numbers.shared_mode');
    }

    /** The number a call to $to leaves from, or null when none can take it today. */
    public function forCall(VoiceCampaign $campaign, string $to): ?VoicePhoneNumber
    {
        if (! $this->shared()) {
            $own = $campaign->phoneNumber;

            return $own && $own->status === 'active' ? $own : null;
        }

        return $this->forDestination($to);
    }

    /** The shared number a call to $to should leave from, with room left in its daily limit. */
    public function forDestination(string $to): ?VoicePhoneNumber
    {
        $pool = VoicePhoneNumber::query()->shared()->where('status', 'active')->orderBy('id')->get()
            ->filter(fn (VoicePhoneNumber $number) => $this->hasRoomToday($number))
            ->values();
        if ($pool->isEmpty()) {
            return null;
        }

        // A number from the person's own country is answered more often.
        $code = VoiceCountryCodes::callingCodeOf($to);
        $local = $code ? $pool->filter(fn ($n) => VoiceCountryCodes::callingCodeOf($n->e164) === $code) : collect();
        $candidates = $local->isNotEmpty() ? $local : $pool;

        // Spread calls: the number with the fewest calls going right now goes first.
        $busy = VoiceCallSession::query()->whereIn('status', VoiceCallSession::ACTIVE_STATUSES)
            ->whereIn('from_number', $candidates->pluck('e164'))
            ->selectRaw('from_number, count(*) as total')->groupBy('from_number')->pluck('total', 'from_number');

        return $candidates->sortBy(fn ($n) => [(int) ($busy[$n->e164] ?? 0), $n->id])->first();
    }

    /** Whether a campaign has anything to call from. */
    public function ready(VoiceCampaign $campaign): bool
    {
        return $this->shared()
            ? VoicePhoneNumber::query()->shared()->where('status', 'active')->exists()
            : $campaign->phoneNumber?->status === 'active';
    }

    /** Calls a number may still place today. Null when it has no daily limit. */
    public function callsLeftToday(VoicePhoneNumber $number): ?int
    {
        if (! $number->shared || blank($number->daily_call_limit)) {
            return null;
        }

        return max(0, $number->daily_call_limit - $this->callsToday($number));
    }

    private function hasRoomToday(VoicePhoneNumber $number): bool
    {
        $left = $this->callsLeftToday($number);

        return $left === null || $left > 0;
    }

    /** Calls placed from this number since midnight, in the platform's time zone. */
    private function callsToday(VoicePhoneNumber $number): int
    {
        return VoiceCallSession::query()->countsAsCall()
            ->where('from_number', $number->e164)
            ->where('created_at', '>=', now(config('app.timezone'))->startOfDay())
            ->count();
    }
}
