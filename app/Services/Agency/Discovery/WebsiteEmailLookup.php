<?php

namespace App\Services\Agency\Discovery;

use App\Services\Platform\ProviderHealth;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * Finds a public business email when the Maps listing did not include one.
 *
 * The Google Maps listing is tried first. If that has none and the business
 * has a website, Mindcase reads the email published on that site. Uses the
 * same Mindcase account as "Find businesses".
 */
class WebsiteEmailLookup
{
    public function __construct(
        protected ?string $apiKey,
        protected string $baseUrl,
    ) {}

    public function isConfigured(): bool
    {
        return filled($this->apiKey);
    }

    /**
     * The email found, or null when none is published. Throws when the
     * provider could not be reached or did not finish.
     */
    public function find(?string $mapsUrl, ?string $website): ?string
    {
        if (filled($mapsUrl)) {
            $email = $this->fromPlace((string) $mapsUrl);

            if ($email !== null) {
                return $email;
            }
        }

        return filled($website) ? $this->fromWebsite((string) $website) : null;
    }

    protected function fromPlace(string $place): ?string
    {
        $payload = $this->run('data/google-maps/places/run', ['urls' => [$place]], 45);
        $row = $payload['data'][0] ?? null;

        if (! is_array($row)) {
            return null;
        }

        foreach (['emails', 'email', 'attributes', 'description', 'additionalInfo', 'owner'] as $key) {
            $email = $this->firstEmail($row[$key] ?? null);

            if ($email !== null) {
                return $email;
            }
        }

        return null;
    }

    protected function fromWebsite(string $website): ?string
    {
        $payload = $this->run('data/leads/contacts/run', ['websites' => [$website], 'maxResults' => 1], 45);

        foreach ($payload['data'] ?? [] as $row) {
            if (! is_array($row)) {
                continue;
            }

            $email = $this->firstEmail($row['email'] ?? null) ?? $this->firstEmail($row['emails'] ?? null);

            if ($email !== null) {
                return $email;
            }
        }

        return null;
    }

    /**
     * @param  array<string, mixed>  $params
     * @return array<string, mixed>
     */
    protected function run(string $path, array $params, int $seconds): array
    {
        $wait = min(45, $seconds);

        $payload = $this->client()
            ->timeout($wait + 15)
            ->post($path.'?wait=true&wait_timeout='.$wait, ['params' => $params])
            ->throw()
            ->json();

        $payload = is_array($payload) ? $payload : [];
        $deadline = time() + $seconds;

        while (! in_array($payload['status'] ?? null, ['completed', 'failed', 'cancelled', 'rejected_balance'], true)
            && filled($payload['job_id'] ?? null)
            && time() < $deadline) {
            sleep(3);

            $next = $this->client()
                ->timeout(15)
                ->get('jobs/'.rawurlencode((string) $payload['job_id']).'/results')
                ->throw()
                ->json();

            $payload = is_array($next) ? $next : [];
        }

        if (($payload['status'] ?? null) === 'rejected_balance') {
            app(ProviderHealth::class)->report('mindcase', 402, 'rejected_balance', 'Email lookup');
        }

        if (($payload['status'] ?? null) !== 'completed') {
            throw new RuntimeException('The email lookup did not finish.');
        }

        return $payload;
    }

    protected function client(): PendingRequest
    {
        return Http::baseUrl(rtrim($this->baseUrl, '/').'/')
            ->withToken((string) $this->apiKey)
            ->acceptJson()
            ->connectTimeout(5);
    }

    protected function firstEmail(mixed $value): ?string
    {
        if (is_string($value)) {
            if (preg_match_all('/[A-Z0-9._%+\-]+@[A-Z0-9.\-]+\.[A-Z]{2,}/i', $value, $matches) > 0) {
                foreach ($matches[0] as $candidate) {
                    if (ContactEmail::isReal($candidate)) {
                        return $candidate;
                    }
                }
            }

            return null;
        }

        if (! is_array($value)) {
            return null;
        }

        foreach ($value as $item) {
            $email = $this->firstEmail($item);

            if ($email !== null) {
                return $email;
            }
        }

        return null;
    }
}
