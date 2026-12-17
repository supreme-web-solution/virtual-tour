<?php

namespace App\Services\Payments;

use Illuminate\Support\Carbon;

class StripeGateway extends Gateway implements RecurringGateway
{
    protected const URL = 'https://api.stripe.com/v1';

    protected function name(): string
    {
        return 'Stripe';
    }

    public function startSubscription(Charge $charge, array $credentials, Checkout $checkout, int $trialDays): array
    {
        $response = $this->send(fn ($http) => $http->withToken($credentials['secret_key'] ?? '')->asForm()->post(self::URL.'/checkout/sessions', [
            'mode' => 'subscription',
            'success_url' => $checkout->returnUrl,
            'cancel_url' => $checkout->cancelUrl,
            'client_reference_id' => $charge->reference,
            'customer_email' => $checkout->customerEmail,
            'line_items' => [[
                'quantity' => 1,
                'price_data' => [
                    'currency' => strtolower($charge->currency),
                    'unit_amount' => $charge->amountCents,
                    'recurring' => ['interval' => 'month'],
                    'product_data' => ['name' => $checkout->title],
                ],
            ]],
            'subscription_data' => array_filter([
                'trial_period_days' => $trialDays,
                'metadata' => ['reference' => $charge->reference],
            ]),
        ]));

        if ($response->failed() || blank($response->json('url'))) {
            throw $this->failed('open a checkout', $response);
        }

        return ['url' => (string) $response->json('url'), 'external_id' => (string) $response->json('id')];
    }

    public function checkoutSubscription(string $externalId, array $credentials): RemoteSubscription
    {
        $response = $this->send(fn ($http) => $http->withToken($credentials['secret_key'] ?? '')->get(self::URL.'/checkout/sessions/'.rawurlencode($externalId)));

        if ($response->successful() && $response->json('status') === 'complete' && filled($response->json('subscription'))) {
            return $this->subscription((string) $response->json('subscription'), $credentials);
        }

        return new RemoteSubscription($response->json('status') === 'expired' ? RemoteSubscription::CANCELLED : RemoteSubscription::PENDING);
    }

    public function subscription(string $id, array $credentials): RemoteSubscription
    {
        $response = $this->send(fn ($http) => $http->withToken($credentials['secret_key'] ?? '')
            ->get(self::URL.'/subscriptions/'.rawurlencode($id), ['expand' => ['latest_invoice']]));

        if ($response->failed()) {
            throw $this->failed('check a subscription', $response);
        }

        // A new period only counts once its invoice has actually been paid.
        $unpaid = in_array($response->json('latest_invoice.status'), ['draft', 'open'], true);

        $state = match ($response->json('status')) {
            'trialing' => RemoteSubscription::TRIALING,
            'active' => $unpaid ? RemoteSubscription::PENDING : RemoteSubscription::ACTIVE,
            'past_due', 'unpaid', 'paused' => RemoteSubscription::PAST_DUE,
            'canceled', 'incomplete_expired' => RemoteSubscription::CANCELLED,
            default => RemoteSubscription::PENDING,
        };

        // Newer Stripe API versions keep the period on the item.
        $end = $response->json('current_period_end') ?? $response->json('items.data.0.current_period_end');
        $amount = $response->json('items.data.0.price.unit_amount');
        $currency = $response->json('items.data.0.price.currency');

        return new RemoteSubscription(
            state: $state,
            id: $id,
            periodEnd: is_numeric($end) ? Carbon::createFromTimestamp((int) $end) : null,
            amountCents: is_numeric($amount) ? (int) $amount : null,
            currency: is_string($currency) ? strtoupper($currency) : null,
            reference: $response->json('metadata.reference'),
        );
    }

    public function cancelSubscription(string $id, array $credentials): void
    {
        $response = $this->send(fn ($http) => $http->withToken($credentials['secret_key'] ?? '')->delete(self::URL.'/subscriptions/'.rawurlencode($id)));

        if ($response->failed() && $this->subscription($id, $credentials)->state !== RemoteSubscription::CANCELLED) {
            throw $this->failed('cancel a subscription', $response);
        }
    }

    public function cardUrl(string $id, array $credentials, string $returnUrl): string
    {
        $key = $credentials['secret_key'] ?? '';
        $subscription = $this->send(fn ($http) => $http->withToken($key)->get(self::URL.'/subscriptions/'.rawurlencode($id)));
        $response = $this->send(fn ($http) => $http->withToken($key)->asForm()->post(self::URL.'/billing_portal/sessions', [
            'customer' => (string) $subscription->json('customer'),
            'return_url' => $returnUrl,
        ]));

        if ($response->failed() || blank($response->json('url'))) {
            throw $this->failed('open the card page', $response);
        }

        return (string) $response->json('url');
    }

    public function verify(array $credentials): array
    {
        $key = $credentials['secret_key'] ?? '';

        if (preg_match('/^(sk|rk)_(live|test)_[A-Za-z0-9]+$/', $key) !== 1) {
            throw new PaymentException(__('Paste the secret key that starts with sk_live_ or sk_test_.'));
        }

        // Listing checkout sessions proves the key can do the one thing we need.
        $this->ensureKeyAccepted($this->send(fn ($http) => $http->withToken($key)->get(self::URL.'/checkout/sessions', ['limit' => 1])));

        return $credentials;
    }

    public function start(Charge $charge, array $credentials, Checkout $checkout): array
    {
        $response = $this->send(fn ($http) => $http->withToken($credentials['secret_key'] ?? '')->asForm()->post(self::URL.'/checkout/sessions', [
            'mode' => 'payment',
            'success_url' => $checkout->returnUrl,
            'cancel_url' => $checkout->cancelUrl,
            'client_reference_id' => $charge->reference,
            'customer_email' => $checkout->customerEmail,
            'line_items' => [[
                'quantity' => 1,
                'price_data' => [
                    'currency' => strtolower($charge->currency),
                    'unit_amount' => $charge->amountCents,
                    'product_data' => ['name' => $checkout->title],
                ],
            ]],
        ]));

        if ($response->failed() || blank($response->json('url'))) {
            throw $this->failed('open a checkout', $response);
        }

        return ['url' => (string) $response->json('url'), 'external_id' => (string) $response->json('id')];
    }

    public function check(Charge $charge, array $credentials): PaymentState
    {
        $response = $this->send(fn ($http) => $http->withToken($credentials['secret_key'] ?? '')->get(self::URL.'/checkout/sessions/'.rawurlencode((string) $charge->externalId)));

        if ($response->failed()) {
            return PaymentState::pending();
        }

        if ($response->json('payment_status') === 'paid') {
            return PaymentState::paid((int) $response->json('amount_total'), (string) $response->json('currency'));
        }

        return $response->json('status') === 'expired' ? PaymentState::failed() : PaymentState::pending();
    }
}
