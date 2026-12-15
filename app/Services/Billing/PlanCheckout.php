<?php

namespace App\Services\Billing;

use App\Enums\PaymentProvider;
use App\Models\Plan;
use App\Models\PlanPayment;
use App\Models\User;
use App\Models\Workspace;
use App\Services\Payments\Charge;
use App\Services\Payments\Checkout;
use App\Services\Payments\PaymentException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * Agencies paying Tourverse for a plan by card, one month at a time into
 * Tourverse's own Stripe or PayPal account. It can be switched off, and
 * assigning plans by hand always works either way.
 *
 * A payment buys one month. Nothing is charged again by itself: when the month
 * ends the workspace goes back to the default plan until it pays again.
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

        $payment = PlanPayment::create([
            'workspace_id' => $workspace->id,
            'plan_id' => $plan->id,
            'user_id' => $user->id,
            'provider' => $provider,
            'reference' => 'tvp-'.Str::lower(Str::random(28)),
            'amount_cents' => $plan->price_monthly,
            'currency' => $plan->currency,
            'status' => 'pending',
        ]);

        $started = $provider->gateway()->start(Charge::of($payment), $this->credentials($provider), new Checkout(
            title: __(':app :plan plan, one month', ['app' => config('app.name'), 'plan' => $plan->name]),
            customerEmail: $user->email,
            returnUrl: route('billing.return', $payment->reference),
            cancelUrl: route('billing.index', ['payment' => 'cancelled']),
        ));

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
            $state = $payment->provider->gateway()->check(Charge::of($payment), $this->credentials($payment->provider));
        } catch (PaymentException) {
            return 'pending';
        }

        $payment->update(['checked_at' => now(), 'status' => $state->status === 'failed' ? 'failed' : 'pending']);

        if ($state->status !== 'paid') {
            return $state->status;
        }

        if ($state->amountCents !== (int) $payment->amount_cents || $state->currency !== $payment->currency) {
            Log::warning('A plan payment did not match its plan.', ['payment_id' => $payment->id]);

            return 'pending';
        }

        DB::transaction(function () use ($payment): void {
            // Only the first confirmation of an attempt counts.
            if (PlanPayment::whereKey($payment->id)->where('status', 'pending')->update(['status' => 'paid', 'paid_at' => now()]) === 0) {
                return;
            }

            $workspace = Workspace::whereKey($payment->workspace_id)->lockForUpdate()->firstOrFail();
            $plan = Plan::findOrFail($payment->plan_id);
            $current = $workspace->subscriptions()->current()->first();

            // Paying again for the same plan before it ends adds a month to the end.
            $from = $current !== null
                && $current->plan_id === $plan->id
                && $current->provider === $payment->provider->value
                && $current->current_period_end?->isFuture()
                    ? $current->current_period_end
                    : now();

            $subscription = $this->subscriptions->assign(
                $workspace,
                $plan,
                $payment->user,
                periodEnd: $from->copy()->addMonthsNoOverflow((int) config('plans.period_months', 1)),
                notes: "Paid online ({$payment->provider->label()}, {$payment->reference})",
                provider: $payment->provider->value,
                autoRenew: false,
            );

            $payment->update(['subscription_id' => $subscription->id]);
        });

        return 'paid';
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
