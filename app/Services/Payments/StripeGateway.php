<?php

namespace App\Services\Payments;

class StripeGateway extends Gateway
{
    protected const URL = 'https://api.stripe.com/v1';

    protected function name(): string
    {
        return 'Stripe';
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
