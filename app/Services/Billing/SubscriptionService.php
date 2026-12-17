<?php

namespace App\Services\Billing;

use App\Enums\PaymentProvider;
use App\Enums\SubscriptionStatus;
use App\Models\Plan;
use App\Models\Subscription;
use App\Models\SubscriptionPeriod;
use App\Models\User;
use App\Models\Workspace;
use App\Services\ActivityLogger;
use App\Services\Credits\CreditService;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Plan assignment and renewal. An admin can assign plans by hand ("manual"
 * provider, renewing by itself), agencies can pay for one month at a time
 * through PlanCheckout (those do not renew by themselves), and every workspace
 * starts on the default plan.
 */
class SubscriptionService
{
    public function __construct(
        protected CreditService $credits,
        protected EntitlementService $entitlements,
        protected ActivityLogger $activity,
    ) {}

    /**
     * Put a new workspace on the default plan, if plans are configured.
     */
    public function startDefault(Workspace $workspace): ?Subscription
    {
        $plan = $this->entitlements->defaultPlan();

        if ($plan === null || $workspace->subscriptions()->current()->exists()) {
            return null;
        }

        return $this->assign($workspace, $plan, null, provider: 'default');
    }

    /**
     * Switch the workspace to a plan. The previous subscription is cancelled
     * and the new plan's monthly credits are granted for the first period.
     */
    public function assign(
        Workspace $workspace,
        Plan $plan,
        ?User $by,
        SubscriptionStatus $status = SubscriptionStatus::Active,
        ?CarbonInterface $periodEnd = null,
        ?string $notes = null,
        string $provider = 'manual',
        bool $autoRenew = true,
        ?string $providerReference = null,
        ?int $credits = null,
    ): Subscription {
        $replaced = [];
        $subscription = DB::transaction(function () use ($workspace, $plan, $by, $status, $periodEnd, $notes, $provider, $autoRenew, $providerReference, $credits, &$replaced): Subscription {
            $workspace->subscriptions()->current()->lockForUpdate()->get()
                ->each(function (Subscription $old) use (&$replaced): void {
                    $old->update(['status' => SubscriptionStatus::Cancelled, 'cancelled_at' => now()]);
                    $replaced[] = $old;
                });

            $start = now();
            $end = $periodEnd ?? $start->copy()->addMonthsNoOverflow((int) config('plans.period_months', 1));

            $subscription = new Subscription([
                'plan_id' => $plan->id,
                'status' => $status,
                'provider' => $provider,
                'provider_reference' => $providerReference,
                'current_period_start' => $start,
                'current_period_end' => $end,
                'auto_renew' => $autoRenew,
                'assigned_by' => $by?->id,
                'notes' => $notes,
            ]);
            $subscription->workspace_id = $workspace->id;
            $subscription->save();

            $this->startPeriod($subscription, $start, $end, $credits);

            return $subscription;
        });

        // Outside the transaction: talking to the provider must not hold locks.
        foreach ($replaced as $old) {
            $this->stopCharging($old);
        }

        $this->entitlements->forget($workspace->id);
        $this->activity->log($workspace->id, $by, 'subscription.assigned', "Plan changed to {$plan->name}", $subscription);

        return $subscription;
    }

    /**
     * Stop a subscription. The workspace falls back to the default plan.
     */
    public function cancel(Subscription $subscription, ?User $by): void
    {
        $subscription->update(['status' => SubscriptionStatus::Cancelled, 'cancelled_at' => now()]);
        $this->stopCharging($subscription);

        $this->entitlements->forget($subscription->workspace_id);
        $this->activity->log($subscription->workspace_id, $by, 'subscription.cancelled', "Plan {$subscription->plan->name} cancelled", $subscription);
    }

    /**
     * Tell the provider to take no more money for this subscription.
     * `auto_renew` stays on until that works, so renewDue() tries again.
     */
    public function stopCharging(Subscription $subscription): bool
    {
        $provider = PaymentProvider::tryFrom($subscription->provider);

        if ($provider !== null && $subscription->auto_renew && $subscription->provider_reference !== null) {
            try {
                $provider->recurring()->cancelSubscription($subscription->provider_reference, app(PlanCheckout::class)->credentials($provider));
            } catch (Throwable $exception) {
                report($exception);

                return false;
            }
        }

        $subscription->update(['auto_renew' => false]);

        return true;
    }

    /**
     * Roll every due subscription into its next period (granting that
     * period's credits once), and give plan-less workspaces the default plan.
     *
     * Months paid for online that have run out end here: the workspace goes
     * back to the default plan until it pays again.
     *
     * @return array{renewed: int, started: int, ended: int}
     */
    public function renewDue(): array
    {
        $renewed = 0;
        $ended = 0;

        Subscription::current()
            ->where('auto_renew', false)
            ->whereIn('provider', PaymentProvider::values())
            ->where('current_period_end', '<=', now())
            ->each(function (Subscription $subscription) use (&$ended): void {
                $this->cancel($subscription, null);
                $ended++;
            });

        // Card subscriptions: the provider is asked whether the next month was paid.
        Subscription::current()
            ->where('auto_renew', true)
            ->whereIn('provider', PaymentProvider::values())
            ->whereNotNull('provider_reference')
            ->where(fn ($query) => $query->where('current_period_end', '<=', now())->orWhere('status', SubscriptionStatus::PastDue))
            ->each(function (Subscription $subscription) use (&$renewed): void {
                if (app(RecurringBilling::class)->sync($subscription)) {
                    $renewed++;
                }
            });

        // A cancellation the provider did not take the first time.
        Subscription::query()
            ->where('status', SubscriptionStatus::Cancelled)
            ->where('auto_renew', true)
            ->whereIn('provider', PaymentProvider::values())
            ->whereNotNull('provider_reference')
            ->each(fn (Subscription $subscription) => $this->stopCharging($subscription));

        // Plans assigned by hand renew by themselves.
        Subscription::current()
            ->where('auto_renew', true)
            ->whereNotIn('provider', PaymentProvider::values())
            ->where('current_period_end', '<=', now())
            ->with('plan')
            ->each(function (Subscription $subscription) use (&$renewed): void {
                DB::transaction(function () use ($subscription): void {
                    $subscription = Subscription::lockForUpdate()->with('plan')->findOrFail($subscription->id);

                    if ($subscription->current_period_end === null || $subscription->current_period_end->isFuture()) {
                        return;
                    }

                    // If renewals were missed, skip to the period containing today: credits are not stacked.
                    $months = (int) config('plans.period_months', 1);
                    $start = $subscription->current_period_end->copy();

                    while ($start->copy()->addMonthsNoOverflow($months)->lessThanOrEqualTo(now())) {
                        $start = $start->addMonthsNoOverflow($months);
                    }

                    $end = $start->copy()->addMonthsNoOverflow($months);
                    $subscription->update(['current_period_start' => $start, 'current_period_end' => $end]);
                    $this->startPeriod($subscription, $start, $end);
                });

                $renewed++;
            });

        $started = 0;

        if ($this->entitlements->defaultPlan() !== null) {
            Workspace::whereDoesntHave('subscriptions', fn ($query) => $query->current())
                ->each(function (Workspace $workspace) use (&$started): void {
                    if ($this->startDefault($workspace) !== null) {
                        $started++;
                    }
                });
        }

        $this->entitlements->forget();

        return ['renewed' => $renewed, 'started' => $started, 'ended' => $ended];
    }

    /**
     * Open a billing period and grant its credits, once.
     *
     * @param  int|null  $credits  Null grants the plan's monthly credits.
     */
    public function startPeriod(Subscription $subscription, CarbonInterface $start, CarbonInterface $end, ?int $credits = null): SubscriptionPeriod
    {
        $period = $subscription->periods()->firstOrCreate(['starts_at' => $start], ['ends_at' => $end]);

        $plan = $subscription->loadMissing('plan')->plan;
        $credits ??= $plan->monthlyCredits();

        if ($credits > 0 && (int) $period->credits_granted === 0) {
            $this->credits->grant($subscription->workspace_id, $credits, "{$plan->name} plan monthly credits", null, $period);
            $period->update(['credits_granted' => $credits]);
        }

        return $period;
    }
}
