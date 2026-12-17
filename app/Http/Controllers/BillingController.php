<?php

namespace App\Http\Controllers;

use App\Enums\Entitlement;
use App\Enums\PaymentProvider;
use App\Models\CreditTransaction;
use App\Models\Plan;
use App\Models\PlanPayment;
use App\Models\User;
use App\Services\Billing\EntitlementService;
use App\Services\Billing\PlanCheckout;
use App\Services\Credits\CreditService;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Plan, usage and credits for the current workspace. Changing plan is done by
 * card when plan checkout is switched on, otherwise by contacting the platform team.
 */
class BillingController extends Controller
{
    public function index(Request $request, EntitlementService $entitlements, CreditService $credits, PlanCheckout $checkout): Response
    {
        /** @var User $user */
        $user = $request->user();
        $workspace = $user->currentWorkspace;
        abort_unless($workspace !== null && (bool) $user->roleIn($workspace)?->canManage(), 403);

        $subscription = $workspace->currentSubscription;
        $wallet = $credits->wallet($workspace->id);
        $current = $entitlements->plan($workspace->id);
        $providers = $checkout->enabled() ? $checkout->providers() : [];

        return Inertia::render('billing/Index', [
            'summary' => $entitlements->summary($workspace->id),
            'subscription' => $subscription === null ? null : [
                'status' => $subscription->status->value,
                'status_label' => $subscription->status->label(),
                'current_period_end' => $subscription->current_period_end?->toIso8601String(),
                'auto_renew' => $subscription->auto_renew,
                'paid_online' => PaymentProvider::tryFrom($subscription->provider) !== null,
                // Still charged every month, so it can be cancelled or its card changed.
                'renews_by_card' => $subscription->isCardSubscription() && $subscription->auto_renew,
                'grace_ends_at' => $subscription->grace_ends_at?->toIso8601String(),
            ],
            'cancelled' => $request->query('payment') === 'cancelled',
            'checkout' => [
                'trial_days' => $providers === [] ? 0 : $checkout->freeTrialDays($workspace),
                'providers' => array_map(fn (PaymentProvider $provider): array => ['value' => $provider->value, 'label' => $provider->label()], $providers),
                'payments' => PlanPayment::where('workspace_id', $workspace->id)->where('status', 'paid')->with('plan')->latest('paid_at')->limit(10)->get()
                    ->map(fn (PlanPayment $payment): array => [
                        'id' => $payment->id,
                        'plan' => $payment->plan->name,
                        'amount_cents' => (int) $payment->amount_cents,
                        'currency' => $payment->currency,
                        'provider' => $payment->provider->label(),
                        'paid_at' => $payment->paid_at?->toIso8601String(),
                    ])->values(),
            ],
            'credits' => [
                'balance' => $wallet->balance,
                'reserved' => $wallet->reserved,
                'available' => $wallet->available(),
                'recent' => CreditTransaction::where('workspace_id', $workspace->id)
                    ->whereIn('transaction_type', ['grant', 'charge'])
                    ->latest('id')
                    ->limit(20)
                    ->get()
                    ->map(fn (CreditTransaction $transaction): array => [
                        'id' => $transaction->id,
                        'type' => $transaction->transaction_type,
                        'amount' => $transaction->amount,
                        'description' => $transaction->description,
                        'created_at' => $transaction->created_at->toIso8601String(),
                    ])->values(),
            ],
            'plans' => Plan::where('is_active', true)->orderBy('sort_order')->orderBy('id')->get()
                ->map(fn (Plan $plan): array => [
                    'id' => $plan->ulid,
                    'name' => $plan->name,
                    'description' => $plan->description,
                    'price_monthly' => $plan->price_monthly,
                    'currency' => $plan->currency,
                    'is_current' => $current?->is($plan) ?? false,
                    'pay_with' => array_values(array_map(
                        fn (PaymentProvider $provider): string => $provider->value,
                        array_filter($providers, fn (PaymentProvider $provider): bool => $checkout->canBuy($plan, $provider)),
                    )),
                    'limits' => array_map(fn (Entitlement $entitlement): array => [
                        'key' => $entitlement->value,
                        'label' => $entitlement->label(),
                        'value' => $plan->entitlement($entitlement),
                    ], Entitlement::cases()),
                ])->values(),
            'contactEmail' => config('mail.from.address'),
        ]);
    }
}
