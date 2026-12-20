<?php

namespace App\Services\Agency\Discovery;

use App\Services\Platform\ProviderHealth;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * Real estate agent search through Mindcase's Zillow agents API: name,
 * brokerage and, where the agent lists them, email and phone.
 */
class AgentFinder
{
    /** Seconds Mindcase may hold a run request open before returning a job id. */
    public const WAIT_TIMEOUT = 45;

    public function __construct(
        protected ?string $apiKey,
        protected string $baseUrl,
    ) {}

    public function isConfigured(): bool
    {
        return filled($this->apiKey);
    }

    /**
     * @throws RequestException
     */
    public function start(string $location, int $maxResults): AgentResult
    {
        $response = $this->client()
            ->timeout(self::WAIT_TIMEOUT + 10)
            ->post('data/zillow/agents/run?wait=true&wait_timeout='.self::WAIT_TIMEOUT, [
                'params' => ['location' => $location, 'maxResults' => $maxResults],
            ])
            ->throw();

        return $this->toResult((array) $response->json());
    }

    /**
     * @throws RequestException
     */
    public function poll(string $jobId): AgentResult
    {
        $response = $this->client()
            ->timeout(15)
            ->retry([500, 2000], 0, fn (Throwable $exception): bool => $exception instanceof ConnectionException
                || ($exception instanceof RequestException
                    && ($exception->response->serverError() || $exception->response->status() === 429)))
            ->get('jobs/'.rawurlencode($jobId).'/results')
            ->throw();

        $payload = (array) $response->json();
        $payload['job_id'] ??= $jobId;

        return $this->toResult($payload);
    }

    protected function client(): PendingRequest
    {
        return Http::baseUrl($this->baseUrl)
            ->withToken((string) $this->apiKey)
            ->acceptJson()
            ->connectTimeout(5);
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    protected function toResult(array $payload): AgentResult
    {
        $status = $payload['status'] ?? null;
        $jobId = isset($payload['job_id']) ? (string) $payload['job_id'] : null;

        if ($status === 'completed' && ! ($payload['truncated'] ?? false)) {
            $agents = [];

            foreach ((array) ($payload['data'] ?? []) as $row) {
                if (is_array($row) && ($agent = $this->agent($row)) !== null) {
                    $agents[$agent['place_id']] = $agent;
                }
            }

            return new AgentResult(AgentResult::COMPLETED, $jobId, array_values($agents));
        }

        if ($status === 'rejected_balance') {
            app(ProviderHealth::class)->report('mindcase', 402, 'rejected_balance', 'Agent finder');
        }

        if (in_array($status, ['failed', 'cancelled', 'rejected_balance'], true)) {
            $raw = trim((string) ($payload['error'] ?? ''));

            return new AgentResult(
                status: AgentResult::FAILED,
                jobId: $jobId,
                error: $status === 'rejected_balance' || ! str_contains(strtolower($raw), 'location')
                    ? __('Agent search is unavailable right now. Please try again later.')
                    : __('That location was not recognised. Use a city or ZIP code, such as "Austin, TX", then search again.'),
                detail: $status === 'rejected_balance' ? 'Mindcase wallet balance is too low (rejected_balance).' : ($raw ?: "Mindcase status: {$status}"),
            );
        }

        return new AgentResult(AgentResult::RUNNING, $jobId);
    }

    /**
     * One agent row. Column names arrive as headings ("Agent Name") or as
     * camelCase keys, so both are read the same way.
     *
     * @param  array<string, mixed>  $row
     * @return array{place_id: string, name: string, brokerage: string|null, title: string|null, team: string|null, phone: string|null, email: string|null, website: string|null, profile_url: string|null, rating: float|null, reviews_count: int|null, sales_last_year: int|null, city: string|null, state: string|null, address: string|null, service_areas: string|null}|null
     */
    protected function agent(array $row): ?array
    {
        $values = [];

        foreach ($row as $key => $value) {
            $values[preg_replace('/[^a-z0-9]/', '', strtolower((string) $key))] = $value;
        }

        $name = $this->text($values, 'agentname', 'name');
        $profile = $this->text($values, 'profileurl');
        $id = $this->text($values, 'agentid', 'username') ?? $profile;

        if ($name === null || $id === null) {
            return null;
        }

        $rating = $values['rating'] ?? null;
        $reviews = $values['reviews'] ?? $values['reviewcount'] ?? null;
        $sales = $values['saleslast12months'] ?? null;
        $areas = $values['serviceareas'] ?? $values['servicearea'] ?? null;

        return [
            'place_id' => $id,
            'name' => $name,
            'brokerage' => $this->text($values, 'brokerage'),
            'title' => $this->text($values, 'title'),
            'team' => $this->text($values, 'teamname'),
            'phone' => $this->text($values, 'phone', 'businessphone'),
            'email' => $this->email($values['email'] ?? null),
            'website' => $this->text($values, 'website'),
            'profile_url' => $profile,
            'rating' => is_numeric($rating) ? round((float) $rating, 1) : null,
            'reviews_count' => is_numeric($reviews) ? (int) $reviews : null,
            'sales_last_year' => is_numeric($sales) ? (int) $sales : null,
            'city' => $this->text($values, 'city'),
            'state' => $this->text($values, 'state'),
            'address' => $this->text($values, 'address'),
            'service_areas' => is_array($areas) ? implode(', ', array_filter(array_map(fn ($area): string => is_scalar($area) ? trim((string) $area) : '', $areas))) ?: null : (is_string($areas) && trim($areas) !== '' ? trim($areas) : null),
        ];
    }

    /**
     * @param  array<string, mixed>  $values
     */
    protected function text(array $values, string ...$keys): ?string
    {
        foreach ($keys as $key) {
            $value = $values[$key] ?? null;

            if (is_scalar($value) && trim((string) $value) !== '') {
                return trim((string) $value);
            }
        }

        return null;
    }

    protected function email(mixed $value): ?string
    {
        $value = is_array($value) ? ($value[0] ?? null) : $value;

        return is_string($value) && ContactEmail::isReal(trim($value)) ? trim($value) : null;
    }
}
