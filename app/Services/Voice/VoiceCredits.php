<?php

namespace App\Services\Voice;

use App\Models\VoiceCallSession;
use App\Models\VoicePhoneNumber;
use App\Models\Workspace;
use App\Services\Credits\CreditService;

/**
 * Charges calling costs to the workspace's normal AI credits, so there is one
 * balance to top up. Prices come from the admin's calling settings.
 */
class VoiceCredits
{
    public function __construct(private readonly CreditService $wallet) {}

    /** Unlimited plan (or admin override): credits never block a call. */
    public function unlimited(?int $workspaceId = null): bool
    {
        if ($workspaceId === null) {
            return (bool) config('ai_calling.billing.unlimited');
        }

        return app(AiCallingSettings::class)->forWorkspace($workspaceId)['unlimited']
            || $this->wallet->wallet($workspaceId)->hasUnlimitedCredits();
    }

    public function balance(int $workspaceId): float
    {
        $wallet = $this->wallet->wallet($workspaceId);

        return (float) max(0, $wallet->balance - $wallet->reserved);
    }

    /** Monthly rental for one number. Returns the credits charged (0 when free, unlimited or already charged this month). */
    public function chargeNumberFee(VoicePhoneNumber $number): float
    {
        $fee = (int) ceil((float) config('ai_calling.numbers.monthly_fee_credits'));
        $workspaceId = (int) $number->workspace_id;

        // Shared numbers belong to the platform, so no workspace is billed for them.
        if ($number->shared || $fee <= 0 || $workspaceId === 0 || $this->unlimited($workspaceId)
            || ($number->fee_charged_at && $number->fee_charged_at->gt(now()->subMonth()))) {
            return 0.0;
        }

        $this->wallet->spend($workspaceId, $fee, 'Monthly fee for '.$number->e164, $number);
        $number->forceFill(['fee_charged_at' => now()])->save();

        return (float) $fee;
    }

    /** Charge a finished call once. Returns the credits charged. */
    public function chargeCall(VoiceCallSession $session, float $providerCostCents, int $durationSeconds): float
    {
        if ($session->credits_charged !== null) {
            return (float) $session->credits_charged;
        }

        $carrier = $durationSeconds > 0
            ? ceil($durationSeconds / 60) * (float) ($session->carrier_cents_per_minute ?? config('ai_calling.billing.estimated_carrier_cents_per_minute'))
            : 0.0;
        $credits = (int) ceil(($providerCostCents + $carrier) * (float) config('ai_calling.billing.markup') / max(0.01, (float) config('ai_calling.billing.credit_value_cents')));

        if ($credits > 0 && ! $this->unlimited((int) $session->workspace_id)) {
            $this->wallet->spend((int) $session->workspace_id, $credits, 'AI call to '.$session->to_number, $session);
        } else {
            $credits = $this->unlimited((int) $session->workspace_id) ? 0 : $credits;
        }

        $session->forceFill(['credits_charged' => $credits])->save();

        return (float) $credits;
    }

    /** @return array{balance: float, minutes: float, calls: int, unlimited: bool, low: bool} */
    public function summary(int $workspaceId): array
    {
        $balance = $this->balance($workspaceId);
        $unlimited = $this->unlimited($workspaceId);

        return [
            'balance' => round($balance, 2),
            'minutes' => round((float) VoiceCallSession::query()->where('workspace_id', $workspaceId)->sum('duration_seconds') / 60, 1),
            'calls' => VoiceCallSession::query()->where('workspace_id', $workspaceId)->whereNotNull('ended_at')->count(),
            'unlimited' => $unlimited,
            'low' => ! $unlimited && $balance < (float) config('ai_calling.billing.low_balance_credits'),
        ];
    }
}
