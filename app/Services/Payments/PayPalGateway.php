<?php

namespace App\Services\Payments;

use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;

class PayPalGateway extends Gateway implements RecurringGateway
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

    public function startSubscription(Charge $charge, array $credentials, Checkout $checkout, int $trialDays): array
    {
        $plan = $this->billingPlan($charge, $credentials, $checkout->title, $trialDays);
        $response = $this->api($credentials, fn (PendingRequest $http, string $base) => $http->post($base.'/v1/billing/subscriptions', [
            'plan_id' => $plan,
            'custom_id' => $charge->reference,
            'application_context' => [
                'return_url' => $checkout->returnUrl,
                'cancel_url' => $checkout->cancelUrl,
                'user_action' => 'SUBSCRIBE_NOW',
                'shipping_preference' => 'NO_SHIPPING',
            ],
        ]));

        $link = collect((array) $response->json('links'))->first(fn (mixed $link): bool => data_get($link, 'rel') === 'approve');

        if ($response->failed() || $link === null) {
            throw $this->failed('start a subscription', $response);
        }

        return ['url' => (string) data_get($link, 'href'), 'external_id' => (string) $response->json('id')];
    }

    /** PayPal hands back the subscription id when checkout starts, so it is the same question. */
    public function checkoutSubscription(string $externalId, array $credentials): RemoteSubscription
    {
        return $this->subscription($externalId, $credentials);
    }

    public function subscription(string $id, array $credentials): RemoteSubscription
    {
        $response = $this->api($credentials, fn (PendingRequest $http, string $base) => $http->get($base.'/v1/billing/subscriptions/'.rawurlencode($id)));

        if ($response->failed()) {
            throw $this->failed('check a subscription', $response);
        }

        $trial = collect((array) $response->json('billing_info.cycle_executions'))->contains('tenure_type', 'TRIAL')
            && $response->json('billing_info.last_payment') === null;

        $state = match ($response->json('status')) {
            'ACTIVE' => match (true) {
                (int) $response->json('billing_info.failed_payments_count') > 0 => RemoteSubscription::PAST_DUE,
                $trial => RemoteSubscription::TRIALING,
                default => RemoteSubscription::ACTIVE,
            },
            'SUSPENDED' => RemoteSubscription::PAST_DUE,
            'CANCELLED', 'EXPIRED' => RemoteSubscription::CANCELLED,
            default => RemoteSubscription::PENDING,
        };

        $next = $response->json('billing_info.next_billing_time');

        return new RemoteSubscription(
            state: $state,
            id: $id,
            periodEnd: is_string($next) ? Carbon::parse($next) : null,
            reference: $response->json('custom_id'),
        );
    }

    public function cancelSubscription(string $id, array $credentials): void
    {
        $response = $this->api($credentials, fn (PendingRequest $http, string $base) => $http->post($base.'/v1/billing/subscriptions/'.rawurlencode($id).'/cancel', ['reason' => 'Cancelled']));

        if ($response->failed() && $this->subscription($id, $credentials)->state !== RemoteSubscription::CANCELLED) {
            throw $this->failed('cancel a subscription', $response);
        }
    }

    public function cardUrl(string $id, array $credentials, string $returnUrl): string
    {
        return ($credentials['mode'] ?? '') === 'sandbox'
            ? 'https://www.sandbox.paypal.com/myaccount/autopay/'
            : 'https://www.paypal.com/myaccount/autopay/';
    }

    /**
     * PayPal subscribes people to a "billing plan", which sits under a
     * "product". One is made for each price and remembered.
     *
     * @param  array<string, string>  $credentials
     */
    protected function billingPlan(Charge $charge, array $credentials, string $title, int $trialDays): string
    {
        $key = 'paypal-billing-plan:'.sha1(implode('|', [$credentials['client_id'] ?? '', $charge->amountCents, $charge->currency, $title, $trialDays]));

        if (is_string($cached = Cache::get($key))) {
            return $cached;
        }

        $product = $this->api($credentials, fn (PendingRequest $http, string $base) => $http->post($base.'/v1/catalogs/products', [
            'name' => mb_substr($title, 0, 127),
            'type' => 'SERVICE',
        ]));

        if ($product->failed()) {
            throw $this->failed('create a product', $product);
        }

        $price = fn (int $cents): array => ['fixed_price' => ['value' => number_format($cents / 100, 2, '.', ''), 'currency_code' => $charge->currency]];
        $cycles = [];

        if ($trialDays > 0) {
            $cycles[] = ['tenure_type' => 'TRIAL', 'sequence' => 1, 'total_cycles' => 1, 'frequency' => ['interval_unit' => 'DAY', 'interval_count' => min($trialDays, 365)], 'pricing_scheme' => $price(0)];
        }

        $cycles[] = ['tenure_type' => 'REGULAR', 'sequence' => count($cycles) + 1, 'total_cycles' => 0, 'frequency' => ['interval_unit' => 'MONTH', 'interval_count' => 1], 'pricing_scheme' => $price($charge->amountCents)];

        $plan = $this->api($credentials, fn (PendingRequest $http, string $base) => $http->post($base.'/v1/billing/plans', [
            'product_id' => (string) $product->json('id'),
            'name' => mb_substr($title, 0, 127),
            'billing_cycles' => $cycles,
            'payment_preferences' => ['auto_bill_outstanding' => true, 'payment_failure_threshold' => 3],
        ]));

        if ($plan->failed() || blank($plan->json('id'))) {
            throw $this->failed('create a billing plan', $plan);
        }

        Cache::forever($key, (string) $plan->json('id'));

        return (string) $plan->json('id');
    }

    /**
     * @param  array<string, string>  $credentials
     * @param  callable(PendingRequest, string): Response  $call
     */
    protected function api(array $credentials, callable $call): Response
    {
        $token = $this->accessToken($credentials);

        return $this->send(fn (PendingRequest $http) => $call($http->withToken($token), $this->base($credentials)));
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
