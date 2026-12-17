<?php

namespace App\Http\Controllers;

use App\Enums\PaymentProvider;
use App\Models\Plan;
use App\Models\PlanPayment;
use App\Models\Subscription;
use App\Models\User;
use App\Models\Workspace;
use App\Services\Billing\PlanCheckout;
use App\Services\Billing\RecurringBilling;
use App\Services\Payments\PaymentException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

/**
 * Agencies subscribing to a Tourverse plan by card.
 */
class BillingCheckoutController extends Controller
{
    public function __construct(protected PlanCheckout $checkout) {}

    public function store(Request $request): Response
    {
        [$user, $workspace] = $this->manager($request);

        abort_unless($this->checkout->enabled(), 404);

        $data = $request->validate([
            'plan' => ['required', 'string', Rule::exists('plans', 'ulid')->where('is_active', true)],
            'provider' => ['required', Rule::enum(PaymentProvider::class)],
        ]);

        try {
            return Inertia::location($this->checkout->start(
                $workspace,
                $user,
                Plan::where('ulid', $data['plan'])->firstOrFail(),
                PaymentProvider::from($data['provider']),
            ));
        } catch (PaymentException $exception) {
            throw ValidationException::withMessages(['plan' => $exception->getMessage()]);
        }
    }

    /**
     * Where the provider sends the agency back to. The provider is asked what
     * happened; the address alone proves nothing.
     */
    public function return(Request $request, string $reference): RedirectResponse
    {
        [, $workspace] = $this->manager($request);

        $payment = PlanPayment::where('reference', $reference)->where('workspace_id', $workspace->id)->firstOrFail();
        $status = $this->checkout->confirm($payment);

        Inertia::flash('toast', match ($status) {
            'paid' => ['type' => 'success', 'message' => __('You are subscribed. Your :plan plan renews on :date.', [
                'plan' => $payment->plan->name,
                'date' => $payment->fresh()?->subscription?->current_period_end?->toFormattedDateString() ?? '',
            ])],
            'failed' => ['type' => 'error', 'message' => __('The payment did not go through, and you were not charged. Please try again.')],
            default => ['type' => 'info', 'message' => __('We are waiting for the payment to be confirmed. Your plan switches on by itself as soon as it is.')],
        });

        return to_route('billing.index');
    }

    /** Stop the monthly charge. The plan stays until the paid time ends. */
    public function cancel(Request $request, RecurringBilling $billing): RedirectResponse
    {
        Inertia::flash('toast', $billing->cancel($this->cardSubscription($request))
            ? ['type' => 'success', 'message' => __('Your subscription is cancelled. You will not be charged again.')]
            : ['type' => 'error', 'message' => __('We could not cancel just now. Please try again in a moment.')]);

        return to_route('billing.index');
    }

    /** Send them to the provider to change the card being charged. */
    public function card(Request $request, RecurringBilling $billing): Response
    {
        $subscription = $this->cardSubscription($request);

        try {
            return Inertia::location($billing->cardUrl($subscription, route('billing.index')));
        } catch (PaymentException $exception) {
            report($exception);

            throw ValidationException::withMessages(['plan' => __('The card page could not be opened. Please try again in a moment.')]);
        }
    }

    protected function cardSubscription(Request $request): Subscription
    {
        [, $workspace] = $this->manager($request);
        $subscription = $workspace->subscriptions()->current()->latest('id')->first();

        abort_unless($subscription !== null && $subscription->isCardSubscription() && $subscription->auto_renew, 404);

        return $subscription;
    }

    /**
     * @return array{0: User, 1: Workspace}
     */
    protected function manager(Request $request): array
    {
        /** @var User $user */
        $user = $request->user();
        $workspace = $user->currentWorkspace;
        abort_unless($workspace !== null && (bool) $user->roleIn($workspace)?->canManage(), 403);

        return [$user, $workspace];
    }
}
