<?php

namespace App\Services\Payments;

use Illuminate\Http\Client\Response;

class PayPalGateway extends Gateway
{
    protected const LIVE = 'https://api-m.paypal.com';

    protected const SANDBOX = 'https://api-m.sandbox.paypal.com';

    protected function name(): string
    {
        return 'PayPal';
    }

    /**
     * Works out by itself whether the keys are live or sandbox ones.
     */
    public function verify(array $credentials): array
    {
        if ($this->token(self::LIVE, $credentials)->successful()) {
            return [...$credentials, 'mode' => 'live'];
        }

        $this->ensureKeyAccepted($this->token(self::SANDBOX, $credentials));

        return [...$credentials, 'mode' => 'sandbox'];
    }

    public function start(Charge $charge, array $credentials, Checkout $checkout): array
    {
        $token = $this->accessToken($credentials);
        $response = $this->send(fn ($http) => $http->withToken($token)->post($this->base($credentials).'/v2/checkout/orders', [
            'intent' => 'CAPTURE',
            'purchase_units' => [[
                'reference_id' => $charge->reference,
                'custom_id' => $charge->reference,
                'description' => mb_substr($checkout->title, 0, 127),
                'amount' => ['currency_code' => $charge->currency, 'value' => number_format($charge->amountCents / 100, 2, '.', '')],
            ]],
            'application_context' => [
                'return_url' => $checkout->returnUrl,
                'cancel_url' => $checkout->cancelUrl,
                'user_action' => 'PAY_NOW',
                'shipping_preference' => 'NO_SHIPPING',
            ],
        ]));

        $link = collect((array) $response->json('links'))->first(fn (mixed $link): bool => in_array(data_get($link, 'rel'), ['approve', 'payer-action'], true));

        if ($response->failed() || $link === null) {
            throw $this->failed('create an order', $response);
        }

        return ['url' => (string) data_get($link, 'href'), 'external_id' => (string) $response->json('id')];
    }

    /**
     * PayPal only takes the money once an approved order is captured, so an
     * approved one is captured here.
     */
    public function check(Charge $charge, array $credentials): PaymentState
    {
        $token = $this->accessToken($credentials);
        $url = $this->base($credentials).'/v2/checkout/orders/'.rawurlencode((string) $charge->externalId);
        $response = $this->send(fn ($http) => $http->withToken($token)->get($url));

        if ($response->successful() && $response->json('status') === 'APPROVED') {
            $response = $this->send(fn ($http) => $http->withToken($token)
                ->withHeaders(['PayPal-Request-Id' => $charge->reference])
                ->withBody('{}', 'application/json')
                ->post($url.'/capture'));
        }

        if ($response->failed()) {
            return PaymentState::pending();
        }

        $capture = $response->json('purchase_units.0.payments.captures.0');

        if (data_get($capture, 'status') === 'COMPLETED') {
            return PaymentState::paid((int) round((float) data_get($capture, 'amount.value') * 100), (string) data_get($capture, 'amount.currency_code'));
        }

        return $response->json('status') === 'VOIDED' ? PaymentState::failed() : PaymentState::pending();
    }

    /**
     * @param  array<string, string>  $credentials
     */
    protected function accessToken(array $credentials): string
    {
        $response = $this->token($this->base($credentials), $credentials);

        if ($response->failed()) {
            throw $this->failed('sign in', $response);
        }

        return (string) $response->json('access_token');
    }

    /**
     * @param  array<string, string>  $credentials
     */
    protected function token(string $base, array $credentials): Response
    {
        return $this->send(fn ($http) => $http->withBasicAuth($credentials['client_id'] ?? '', $credentials['client_secret'] ?? '')
            ->asForm()
            ->post($base.'/v1/oauth2/token', ['grant_type' => 'client_credentials']));
    }

    /**
     * @param  array<string, string>  $credentials
     */
    protected function base(array $credentials): string
    {
        return ($credentials['mode'] ?? '') === 'sandbox' ? self::SANDBOX : self::LIVE;
    }
}
