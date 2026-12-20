<?php

namespace App\Services\Platform;

use App\Enums\PaymentProvider;
use App\Services\Billing\PlanCheckout;
use App\Services\Payments\PaymentException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

/**
 * Checks that a saved key is accepted, using calls that create nothing and
 * cost nothing. Messages are written here; a provider's reply is never passed
 * through, since it can repeat part of the key.
 */
class ConnectionTester
{
    public function __construct(protected PlatformSettings $settings) {}

    /**
     * @return array{ok: bool, message: string, state: string}
     */
    public function test(string $group): array
    {
        if (! $this->settings->connected($group) && $group !== 'resend') {
            return $this->result(false, __('Fill in every field and save first.'));
        }

        try {
            return match ($group) {
                'openai' => $this->check($this->http()->withToken((string) config('services.openai.api_key'))
                    ->get(rtrim((string) config('ai.providers.openai.base_url'), '/').'/models')),
                'skybox' => $this->check($this->http()->withHeaders(['x-api-key' => (string) config('services.skybox.api_key')])
                    ->get(rtrim((string) config('ai.providers.skybox.base_url'), '/').'/skybox/families')),
                // Asking about a request that does not exist: a good key gets "not found".
                'fal' => $this->check($this->http()->withHeaders(['Authorization' => 'Key '.config('services.fal.key')])
                    ->get(rtrim((string) config('ai.providers.fal.queue_url'), '/').'/fal-ai/esrgan/requests/00000000-0000-0000-0000-000000000000/status'), notFoundIsFine: true),
                'mindcase' => $this->check($this->http()->withToken((string) config('services.mindcase.key'))
                    ->get(rtrim((string) config('services.mindcase.base_url'), '/').'/jobs/00000000-0000-0000-0000-000000000000/results'), notFoundIsFine: true),
                'retell' => $this->check($this->http()->withToken((string) config('ai_calling.retell.api_key'))
                    ->get(rtrim((string) config('ai_calling.retell.base_url'), '/').'/list-voices')),
                'zernio' => $this->check($this->http()->withToken((string) config('ai_calling.zernio.api_key'))
                    ->get(rtrim((string) config('ai_calling.zernio.base_url'), '/').'/v1/profiles')),
                'cloudinary' => $this->check($this->http()->withBasicAuth((string) config('services.cloudinary.api_key'), (string) config('services.cloudinary.api_secret'))
                    ->get('https://api.cloudinary.com/v1_1/'.rawurlencode((string) config('services.cloudinary.cloud_name')).'/ping')),
                'cloudflare' => $this->check($this->http()->withToken((string) config('services.cloudflare.api_token'))
                    ->get('https://api.cloudflare.com/client/v4/zones/'.rawurlencode((string) config('services.cloudflare.zone_id')))),
                'resend' => $this->resend(),
                'plan_payments' => $this->planPayments(),
                default => $this->result(false, __('This one cannot be tested.')),
            };
        } catch (ConnectionException) {
            return $this->result(false, __('Could not reach the service. Try again in a moment.'), 'unreachable');
        }
    }

    /**
     * Each saved provider is asked whether its keys work; nothing is charged or created.
     *
     * @return array{ok: bool, message: string, state: string}
     */
    protected function planPayments(): array
    {
        $checkout = app(PlanCheckout::class);
        $providers = $checkout->providers();

        if ($providers === []) {
            return $this->result(false, __('Add a Stripe key or PayPal keys and save first.'));
        }

        $messages = [];
        $ok = true;

        foreach ($providers as $provider) {
            try {
                $provider->gateway()->verify($provider === PaymentProvider::Stripe
                    ? $checkout->credentials($provider)
                    : array_intersect_key($checkout->credentials($provider), array_flip(['client_id', 'client_secret'])));
                $messages[] = __(':provider keys are accepted.', ['provider' => $provider->label()]);
            } catch (PaymentException $exception) {
                $ok = false;
                $messages[] = $exception->getMessage();
            }
        }

        return $this->result($ok, implode(' ', $messages));
    }

    /**
     * @return array{ok: bool, message: string, state: string}
     */
    protected function resend(): array
    {
        if (blank(config('services.resend.key'))) {
            return $this->result(false, __('Add your Resend API key and save first.'));
        }

        $response = $this->http()->withToken((string) config('services.resend.key'))->get('https://api.resend.com/domains');

        if ($response->json('name') === 'restricted_api_key') {
            return $this->result(true, __('The key can send email. It cannot list domains, so use "Send me a test email" to be sure.'));
        }

        if ($response->failed()) {
            return $this->check($response);
        }

        $domain = strtolower((string) str((string) config('mail.from.address'))->after('@'));
        $verified = collect((array) $response->json('data'))
            ->contains(fn (mixed $item): bool => strtolower((string) data_get($item, 'name')) === $domain && data_get($item, 'status') === 'verified');

        return $verified
            ? $this->result(true, __('Connected, and :domain is verified.', ['domain' => $domain]))
            : $this->result(false, __('The key works, but :domain is not verified in Resend yet. Add the DNS records Resend shows for it.', ['domain' => $domain]));
    }

    /**
     * @return array{ok: bool, message: string, state: string}
     */
    protected function check(Response $response, bool $notFoundIsFine = false): array
    {
        return match (true) {
            $response->successful(), $notFoundIsFine && $response->status() === 404 => $this->result(true, __('Connected. The key was accepted.')),
            in_array($response->status(), [401, 403], true) => $this->result(false, __('The key was rejected. Check it was copied in full and is still active.'), 'rejected'),
            $response->status() === 429 => $this->result(false, __('The service says too many requests, or your account is out of funds.'), 'limit'),
            default => $this->result(false, __('The service replied with an error (:status). Try again in a moment.', ['status' => $response->status()])),
        };
    }

    /**
     * @return array{ok: bool, message: string, state: string}
     */
    protected function result(bool $ok, string $message, ?string $state = null): array
    {
        return ['ok' => $ok, 'message' => $message, 'state' => $state ?? ($ok ? 'ok' : 'error')];
    }

    protected function http(): PendingRequest
    {
        return Http::acceptJson()->connectTimeout(5)->timeout(20);
    }
}
