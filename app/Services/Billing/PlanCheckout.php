<?php

namespace App\Services\Billing;

use App\Enums\PaymentProvider;
use App\Enums\SubscriptionStatus;
use App\Models\Plan;
use App\Models\PlanPayment;
use App\Models\Subscription;
use App\Models\User;
use App\Models\Workspace;
use App\Services\Payments\Charge;
use App\Services\Payments\Checkout;
use App\Services\Payments\PaymentException;
use App\Services\Payments\RemoteSubscription;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * Agencies subscribing to a Tourverse plan by card, charged every month into
 * Tourverse's own Stripe or PayPal account. It can be switched off, and
 * assigning plans by hand always works either way. Renewals and failed
 * payments are handled by RecurringBilling.
 */
class PlanCheckout
{
    /** How long an unfinished attempt keeps being checked. */
    public const CHECK_FOR_DAYS = 3;

    public function __construct(protected SubscriptionService $subscriptions) {}

    /**
     * Whether agencies are offered card payment: switched on and at least one provider set up.
     */
    public function enabled(): bool
    {
        return (bool) config('plans.checkout.enabled') && $this->providers() !== [];
    }

    /**
     * @return list<PaymentProvider>
     */
    public function providers(): array
    {
        return array_values(array_filter(PaymentProvider::cases(), fn (PaymentProvider $provider): bool => $this->configured($provider)));
    }

    public function configured(PaymentProvider $provider): bool
    {
        return match ($provider) {
            PaymentProvider::Stripe => filled(config('services.plan_payments.stripe.secret_key')),
            PaymentProvider::PayPal => filled(config('services.plan_payments.paypal.client_id')) && filled(config('services.plan_payments.paypal.client_secret')),
        };
    }

    /**
     * Whether this plan can be paid for with this provider.
     */
    public function canBuy(Plan $plan, PaymentProvider $provider): bool
    {
        return $plan->is_active
            && ! $plan->is_default
            && (int) $plan->price_monthly > 0
            && in_array($plan->currency, $provider->currencies(), true);
    }

    /**
     * Free days this workspace would get: once, before its first card payment.
     */
    public function freeTrialDays(Workspace $workspace): int
    {
        $paidBefore = $workspace->subscriptions()->whereIn('provider', PaymentProvider::values())->exists();

        return $paidBefore ? 0 : max(0, (int) config('plans.checkout.trial_days'));
    }

    /**
     * Days still paid for on this plan after cancelling: subscribing again
     * starts charging only once they are used up.
     */
    protected function daysAlreadyPaid(?Subscription $current, Plan $plan): int
    {
        if ($current === null || $current->plan_id !== $plan->id || $current->auto_renew || PaymentProvider::tryFrom($current->provider) === null) {
            return 0;
        }

        return $current->current_period_end?->isFuture() ? (int) ceil(now()->diffInDays($current->current_period_end)) : 0;
    }

    /**
     * The keys, with PayPal's live or sandbox mode worked out once and remembered.
     *
     * @return array<string, string>
     */
    public function credentials(PaymentProvider $provider): array
    {
        if ($provider === PaymentProvider::Stripe) {
            return ['secret_key' => (string) config('services.plan_payments.stripe.secret_key')];
        }

        $keys = [
            'client_id' => (string) config('services.plan_payments.paypal.client_id'),
            'client_secret' => (string) config('services.plan_payments.paypal.client_secret'),
        ];

        return [...$keys, 'mode' => Cache::remember('plan-paypal-mode:'.sha1($keys['client_id'].$keys['client_secret']), now()->addDay(), fn (): string => $provider->gateway()->verify($keys)['mode'])];
    }

    /**
     * @return string The provider's payment page.
     *
     * @throws PaymentException
     */
    public function start(Workspace $workspace, User $user, Plan $plan, PaymentProvider $provider): string
    {
        if (! $this->enabled() || ! $this->configured($provider) || ! $this->canBuy($plan, $provider)) {
            throw new PaymentException(__('This plan cannot be paid for online right now.'));
        }

        $current = $workspace->subscriptions()->current()->first();

        if ($current !== null && $current->plan_id === $plan->id && $current->auto_renew && $current->isCardSubscription()) {
            throw new PaymentException(__('You are already subscribed to this plan.'));
        }

        $paidDays = $this->daysAlreadyPaid($current, $plan);
        $trialDays = $this->freeTrialDays($workspace);

        $payment = PlanPayment::create([
            'workspace_id' => $workspace->id,
            'plan_id' => $plan->id,
            'user_id' => $user->id,
            'provider' => $provider,
            'reference' => 'tvp-'.Str::lower(Str::random(28)),
            'amount_cents' => $plan->price_monthly,
            'currency' => $plan->currency,
            'trial_days' => $paidDays ?: $trialDays,
            'is_free_trial' => $paidDays === 0 && $trialDays > 0,
            'status' => 'pending',
        ]);

        $started = $provider->recurring()->startSubscription(Charge::of($payment), $this->credentials($provider), new Checkout(
            title: __(':app :plan plan, monthly', ['app' => config('app.name'), 'plan' => $plan->name]),
            customerEmail: $user->email,
            returnUrl: route('billing.return', $payment->reference),
            cancelUrl: route('billing.index', ['payment' => 'cancelled']),
        ), (int) $payment->trial_days);

        $payment->update(['external_id' => $started['external_id']]);

        return $started['url'];
    }

    /**
     * Ask the provider about an attempt and act on the answer. Safe to call
     * any number of times, from anywhere.
     *
     * @return string paid, pending or failed
     */
    public function confirm(PlanPayment $payment): string
    {
        if ($payment->status !== 'pending') {
            return $payment->status;
        }

        try {
            $remote = $payment->provider->recurring()->checkoutSubscription((string) $payment->external_id, $this->credentials($payment->provider));
        } catch (PaymentException) {
            return 'pending';
        }

        $status = $remote->state === RemoteSubscription::CANCELLED ? 'failed' : 'pending';
        $payment->update(['checked_at' => now(), 'status' => $status]);

        if (! in_array($remote->state, [RemoteSubscription::ACTIVE, RemoteSubscription::TRIALING], true)) {
            return $status;
        }

        if (($remote->amountCents !== null && $remote->amountCents !== (int) $payment->amount_cents)
            || ($remote->currency !== null && $remote->currency !== $payment->currency)
            || ($remote->reference !== null && $remote->reference !== $payment->reference)) {
            Log::warning('A plan subscription did not match what was asked for.', ['payment_id' => $payment->id]);

            return 'pending';
        }

        // Only the first confirmation of an attempt counts.
        if (PlanPayment::whereKey($payment->id)->where('status', 'pending')->update(['status' => 'paid', 'paid_at' => now()]) === 1) {
            $this->activate($payment, $remote);
        }

        return 'paid';
    }

    protected function activate(PlanPayment $payment, RemoteSubscription $remote): void
    {
        $workspace = Workspace::findOrFail($payment->workspace_id);
        $plan = Plan::findOrFail($payment->plan_id);

        // PayPal can answer with "now" until the first charge is booked.
        $end = $remote->periodEnd?->isAfter(now()->addDay())
            ? $remote->periodEnd
            : ($payment->trial_days > 0 ? now()->addDays($payment->trial_days) : now()->addMonthNoOverflow());

        $subscription = $this->subscriptions->assign(
            $workspace,
            $plan,
            $payment->user,
            status: $payment->is_free_trial ? SubscriptionStatus::Trialing : SubscriptionStatus::Active,
            periodEnd: $end,
            notes: "Paid online ({$payment->provider->label()}, {$payment->reference})",
            provider: $payment->provider->value,
            autoRenew: true,
            providerReference: $remote->id,
            // Time already paid for had its credits; a free trial gets the trial amount.
            credits: match (true) {
                $payment->is_free_trial => min($plan->monthlyCredits(), max(0, (int) config('plans.checkout.trial_credits'))),
                $payment->trial_days > 0 => 0,
                default => null,
            },
        );

        // Nothing has been charged yet when the first days are free.
        $payment->update(['subscription_id' => $subscription->id, ...($payment->trial_days > 0 ? ['amount_cents' => 0] : [])]);
    }

    /**
     * Catch payments where the agency closed the tab before coming back.
     *
     * @return int how many turned out to be paid
     */
    public function checkPending(): int
    {
        return PlanPayment::query()
            ->where('status', 'pending')
            ->where('created_at', '>=', now()->subDays(self::CHECK_FOR_DAYS))
            ->get()
            ->filter(fn (PlanPayment $payment): bool => $this->confirm($payment) === 'paid')
            ->count();
    }
}
