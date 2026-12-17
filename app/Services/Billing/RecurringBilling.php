<?php

namespace App\Services\Billing;

use App\Enums\PaymentProvider;
use App\Enums\SubscriptionStatus;
use App\Mail\PlanPaymentFailedMail;
use App\Models\PlanPayment;
use App\Models\Subscription;
use App\Services\Payments\PaymentException;
use App\Services\Payments\RemoteSubscription;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Throwable;

/**
 * Keeps card subscriptions in step with the provider. The provider is always
 * asked, never assumed: a month only starts once it says it was paid, and a
 * failed payment starts the grace period before the plan is taken away.
 */
class RecurringBilling
{
    /** Providers report a period end a few hours either way, which is not a new month. */
    private const NEW_PERIOD_AFTER_DAYS = 3;

    public function __construct(
        protected SubscriptionService $subscriptions,
        protected PlanCheckout $checkout,
        protected EntitlementService $entitlements,
    ) {}

    /**
     * @return bool whether a new month started
     */
    public function sync(Subscription $subscription): bool
    {
        $provider = PaymentProvider::tryFrom($subscription->provider);

        if ($provider === null || ! $subscription->isCardSubscription() || ! $subscription->auto_renew || ! $subscription->status->isCurrent()) {
            return false;
        }

        try {
            $remote = $provider->recurring()->subscription((string) $subscription->provider_reference, $this->checkout->credentials($provider));
        } catch (PaymentException $exception) {
            // Never take a plan away because the provider could not be reached.
            report($exception);

            return false;
        }

        $renewed = false;

        if (in_array($remote->state, [RemoteSubscription::ACTIVE, RemoteSubscription::TRIALING], true)) {
            $renewed = $this->advance($subscription, $remote);
        } elseif ($remote->state === RemoteSubscription::PAST_DUE) {
            $this->pastDue($subscription);
        } elseif ($remote->state === RemoteSubscription::CANCELLED) {
            // Cancelled at the provider: keep what was paid for, then end.
            $subscription->update(['auto_renew' => false]);

            if ($subscription->current_period_end === null || $subscription->current_period_end->isPast()) {
                $this->subscriptions->cancel($subscription, null);
            }
        }

        if ($subscription->status === SubscriptionStatus::PastDue && $subscription->grace_ends_at?->isPast()) {
            $this->subscriptions->cancel($subscription, null);
        }

        $this->entitlements->forget($subscription->workspace_id);

        return $renewed;
    }

    protected function advance(Subscription $subscription, RemoteSubscription $remote): bool
    {
        $status = $remote->state === RemoteSubscription::TRIALING ? SubscriptionStatus::Trialing : SubscriptionStatus::Active;
        $start = $subscription->current_period_end ?? now();
        $end = $remote->periodEnd;

        if ($end === null || $end->lessThanOrEqualTo($start->copy()->addDays(self::NEW_PERIOD_AFTER_DAYS))) {
            // Same month. A late payment still ends the grace period.
            if ($subscription->status === SubscriptionStatus::PastDue) {
                $subscription->update(['status' => $status, 'grace_ends_at' => null]);
            }

            return false;
        }

        DB::transaction(function () use ($subscription, $remote, $status, $start, $end): void {
            $subscription->update(['status' => $status, 'grace_ends_at' => null, 'current_period_start' => $start, 'current_period_end' => $end]);
            $this->subscriptions->startPeriod($subscription, $start, $end);
            $this->recordPayment($subscription, $remote, $end);
        });

        return true;
    }

    protected function recordPayment(Subscription $subscription, RemoteSubscription $remote, CarbonInterface $end): void
    {
        $plan = $subscription->loadMissing('plan')->plan;

        $payment = new PlanPayment;
        $payment->forceFill([
            'workspace_id' => $subscription->workspace_id,
            'plan_id' => $plan->id,
            'subscription_id' => $subscription->id,
            'provider' => $subscription->provider,
            'reference' => 'tvp-'.Str::lower(Str::random(28)),
            'external_id' => $remote->id,
            'amount_cents' => $remote->amountCents ?? (int) $plan->price_monthly,
            'currency' => $remote->currency ?? $plan->currency,
            'status' => 'paid',
            'paid_at' => now(),
        ])->save();
    }

    protected function pastDue(Subscription $subscription): void
    {
        if ($subscription->status === SubscriptionStatus::PastDue) {
            return;
        }

        $subscription->update([
            'status' => SubscriptionStatus::PastDue,
            'grace_ends_at' => now()->addDays(max(0, (int) config('plans.checkout.grace_days'))),
        ]);

        try {
            Mail::to($subscription->workspace->owner->email)->queue(new PlanPaymentFailedMail($subscription));
        } catch (Throwable $exception) {
            report($exception);
        }
    }

    /**
     * The agency stops paying. It keeps the plan until the paid time runs out.
     */
    public function cancel(Subscription $subscription): bool
    {
        if (! $this->subscriptions->stopCharging($subscription)) {
            return false;
        }

        // A failed payment has nothing paid left to use up.
        if ($subscription->status === SubscriptionStatus::PastDue) {
            $this->subscriptions->cancel($subscription, null);
        }

        $this->entitlements->forget($subscription->workspace_id);

        return true;
    }

    /**
     * @throws PaymentException
     */
    public function cardUrl(Subscription $subscription, string $returnUrl): string
    {
        $provider = PaymentProvider::from($subscription->provider);

        return $provider->recurring()->cardUrl((string) $subscription->provider_reference, $this->checkout->credentials($provider), $returnUrl);
    }
}
