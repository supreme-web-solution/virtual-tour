<?php

namespace App\Services\Panorama;

use App\Contracts\Panorama\PanoramaGenerationProvider;
use App\Exceptions\ProviderException;
use App\Services\Platform\ProviderHealth;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

/**
 * Blockade Labs Skybox AI.
 *
 * Text-to-panorama and Image2Pano share POST /skybox; Image2Pano needs a
 * Model 4 style and `image_to_pano_init_image`, and rejects extra options
 * such as variant_id, so only documented fields are sent.
 *
 * @see https://docs.blockadelabs.com/api/skybox.html
 */
class SkyboxPanoramaProvider implements PanoramaGenerationProvider
{
    public function name(): string
    {
        return 'skybox';
    }

    public function isConfigured(): bool
    {
        return filled(config('services.skybox.api_key'));
    }

    public function styles(bool $imageToPanorama = false): array
    {
        $model4 = (bool) config('ai.providers.skybox.model_4');

        if (! $this->isConfigured() || ($imageToPanorama && ! $model4)) {
            return [];
        }

        // Only the families list carries Model 4 styles; /skybox/styles stops at Model 3.
        $styles = Cache::remember('skybox:style-families', now()->addHours(6), function (): array {
            $response = $this->send(fn (PendingRequest $http) => $http->get('/skybox/families'));
            $nodes = $response->json('data') ?? $response->json() ?? [];
            $styles = [];

            foreach ($this->stylesIn(is_array($nodes) ? $nodes : []) as $style) {
                $styles[(int) $style['id']] = [
                    'id' => (int) $style['id'],
                    'name' => (string) ($style['name'] ?? 'Style '.$style['id']),
                    'model' => (string) ($style['model'] ?? ''),
                    'model_version' => (string) ($style['model_version'] ?? ''),
                    'max_prompt_length' => (int) ($style['max-char'] ?? 2000),
                    'max_negative_length' => (int) ($style['negative-text-max-char'] ?? 600),
                    'preview_url' => $style['image'] ?? null,
                ];
            }

            // Newest model first, and photorealistic before artistic: the first
            // style is the one used when nobody picks.
            return array_values(collect($styles)->sortBy([
                fn (array $a, array $b): int => (int) $b['model_version'] <=> (int) $a['model_version'],
                fn (array $a, array $b): int => (int) (stripos($b['name'], 'photo') !== false) <=> (int) (stripos($a['name'], 'photo') !== false),
            ])->all());
        });

        $list = array_map(fn (array $style): PanoramaStyle => new PanoramaStyle(
            id: $style['id'],
            name: $style['name'],
            model: $style['model'],
            maxPromptLength: $style['max_prompt_length'],
            maxNegativeLength: $style['max_negative_length'],
            // Image2Pano is documented as requiring a Model 4 style.
            supportsImageToPanorama: $style['model_version'] === '4',
            previewUrl: $style['preview_url'],
        ), $model4 ? $styles : array_values(array_filter($styles, fn (array $style): bool => (int) $style['model_version'] < 4)));

        return array_values($imageToPanorama
            ? array_filter($list, fn (PanoramaStyle $style): bool => $style->supportsImageToPanorama)
            : $list);
    }

    /**
     * Every style in the families tree, however deeply it is grouped.
     *
     * @param  array<array-key, mixed>  $nodes
     * @return list<array<string, mixed>>
     */
    protected function stylesIn(array $nodes): array
    {
        $styles = [];

        foreach (array_filter($nodes, 'is_array') as $node) {
            if (isset($node['items']) && is_array($node['items'])) {
                array_push($styles, ...$this->stylesIn($node['items']));
            } elseif (isset($node['id'], $node['model_version'])) {
                $styles[] = $node;
            }
        }

        return $styles;
    }

    public function generate(string $prompt, ?string $negativePrompt, int $styleId, ?string $webhookUrl): PanoramaStatus
    {
        return $this->submit(array_filter([
            'skybox_style_id' => $styleId,
            'prompt' => $prompt,
            'negative_text' => $negativePrompt,
            'webhook_url' => $webhookUrl,
        ], fn ($value): bool => $value !== null && $value !== ''));
    }

    public function convertImageToPanorama(string $imageUrl, string $prompt, ?string $negativePrompt, int $styleId, ?string $webhookUrl): PanoramaStatus
    {
        return $this->submit(array_filter([
            'skybox_style_id' => $styleId,
            'prompt' => $prompt,
            'negative_text' => $negativePrompt,
            'image_to_pano_init_image' => $imageUrl,
            'webhook_url' => $webhookUrl,
        ], fn ($value): bool => $value !== null && $value !== ''));
    }

    public function getStatus(string $requestId): PanoramaStatus
    {
        $response = $this->send(fn (PendingRequest $http) => $http->get('/imagine/requests/'.rawurlencode($requestId)));

        return $this->normalise($response->json('request') ?? $response->json() ?? []);
    }

    public function cancel(string $requestId): void
    {
        $this->send(fn (PendingRequest $http) => $http->delete('/imagine/requests/'.rawurlencode($requestId)));
    }

    public function parseWebhook(string $rawBody, array $headers): ?PanoramaStatus
    {
        $secret = (string) config('services.skybox.webhook_secret');
        $signature = (string) ($headers['x-signature'] ?? '');
        $timestamp = (int) ($headers['x-timestamp'] ?? 0);
        $tolerance = (int) config('ai.providers.skybox.webhook_tolerance_seconds', 300);

        if ($secret === '' || $signature === '' || abs(time() - $timestamp) > $tolerance) {
            return null;
        }

        if (! hash_equals(hash_hmac('sha256', $rawBody, $secret), $signature)) {
            return null;
        }

        $payload = json_decode($rawBody, true);

        if (! is_array($payload)) {
            return null;
        }

        return $this->normalise(is_array($payload['request'] ?? null) ? $payload['request'] : $payload);
    }

    /**
     * @param  array<string, mixed>  $body
     */
    protected function submit(array $body): PanoramaStatus
    {
        $response = $this->send(fn (PendingRequest $http) => $http->post('/skybox', $body));

        return $this->normalise($response->json() ?? []);
    }

    /**
     * @param  array<string, mixed>  $request
     */
    protected function normalise(array $request): PanoramaStatus
    {
        if (! isset($request['id'])) {
            throw new ProviderException('The 360° service returned an unexpected response.', retryable: true);
        }

        $state = match ($request['status'] ?? null) {
            'complete' => PanoramaStatus::COMPLETED,
            'processing' => PanoramaStatus::PROCESSING,
            'abort' => PanoramaStatus::CANCELLED,
            'error' => PanoramaStatus::FAILED,
            default => PanoramaStatus::QUEUED,
        };

        return new PanoramaStatus(
            requestId: (string) $request['id'],
            state: $state,
            fileUrl: filled($request['file_url'] ?? null) ? (string) $request['file_url'] : null,
            errorMessage: isset($request['error_message']) ? (string) $request['error_message'] : null,
            providerCredits: isset($request['credit_cost']) ? (int) $request['credit_cost'] : null,
            model: isset($request['model']) ? (string) $request['model'] : null,
            raw: $request,
        );
    }

    /**
     * @param  callable(PendingRequest): Response  $call
     */
    protected function send(callable $call): Response
    {
        if (! $this->isConfigured()) {
            throw ProviderException::notConfigured('Skybox');
        }

        $http = Http::baseUrl(rtrim((string) config('ai.providers.skybox.base_url'), '/'))
            ->withHeaders(['x-api-key' => (string) config('services.skybox.api_key')])
            ->acceptJson()
            ->asJson()
            ->timeout((int) config('ai.providers.skybox.timeout', 30));

        try {
            $response = $call($http);
        } catch (ConnectionException $exception) {
            throw new ProviderException('Could not reach the 360° service.', retryable: true, previous: $exception);
        }

        // Skybox reports some refusals as HTTP 200 with "success": false.
        $refused = $response->json('success') === false;

        if ($response->successful() && ! $refused) {
            return $response;
        }

        $status = $refused ? (int) ($response->json('error_code') ?? 400) : $response->status();
        $detail = (string) ($response->json('error') ?? $response->json('message') ?? $response->json('response') ?? 'request failed');

        app(ProviderHealth::class)->report('skybox', $status, $detail, '360° generation');

        throw new ProviderException(
            match (true) {
                $status === 403 => 'The 360° service denied access. Photo-to-360 may not be included in its plan.',
                $status === 429 => 'The 360° service is busy with other generations. Retrying shortly.',
                default => "The 360° service returned an error ({$status}): {$detail}",
            },
            retryable: $status === 429 || $status >= 500,
            status: $status,
        );
    }
}
