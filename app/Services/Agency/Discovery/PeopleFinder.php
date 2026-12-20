<?php

namespace App\Services\Agency\Discovery;

use App\Services\Platform\ProviderHealth;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * Finds the founders, owners and department heads of companies from their
 * websites, through Mindcase's decision makers API. It returns names, titles
 * and LinkedIn pages, not email addresses.
 */
class PeopleFinder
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
     * @param  list<string>  $websites
     *
     * @throws RequestException
     */
    public function start(array $websites, int $perCompany): PeopleResult
    {
        $response = $this->client()
            ->timeout(self::WAIT_TIMEOUT + 10)
            ->post('data/companies/decision-makers/run?wait=true&wait_timeout='.self::WAIT_TIMEOUT, [
                'params' => ['companies' => $websites, 'maxPeople' => $perCompany],
            ])
            ->throw();

        return $this->toResult((array) $response->json());
    }

    /**
     * @throws RequestException
     */
    public function poll(string $jobId): PeopleResult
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
    protected function toResult(array $payload): PeopleResult
    {
        $status = $payload['status'] ?? null;
        $jobId = isset($payload['job_id']) ? (string) $payload['job_id'] : null;

        if ($status === 'completed' && ! ($payload['truncated'] ?? false)) {
            $people = [];

            foreach ((array) ($payload['data'] ?? []) as $row) {
                if (is_array($row) && ($person = $this->person($row)) !== null) {
                    $people[] = $person;
                }
            }

            return new PeopleResult(PeopleResult::COMPLETED, $jobId, $people);
        }

        if ($status === 'rejected_balance') {
            app(ProviderHealth::class)->report('mindcase', 402, 'rejected_balance', 'Decision makers');
        }

        if (in_array($status, ['failed', 'cancelled', 'rejected_balance'], true)) {
            $raw = trim((string) ($payload['error'] ?? ''));

            return new PeopleResult(
                status: PeopleResult::FAILED,
                jobId: $jobId,
                error: __('Decision makers could not be looked up right now. The businesses are still listed.'),
                detail: $status === 'rejected_balance' ? 'Mindcase wallet balance is too low (rejected_balance).' : ($raw ?: "Mindcase status: {$status}"),
            );
        }

        return new PeopleResult(PeopleResult::RUNNING, $jobId);
    }

    /**
     * One person row. Column names arrive as headings ("Full Name") or as
     * camelCase keys, so both are read the same way.
     *
     * @param  array<string, mixed>  $row
     * @return array{domain: string, name: string, title: string|null, seniority: string|null, linkedin_url: string|null, location: string|null}|null
     */
    protected function person(array $row): ?array
    {
        $values = [];

        foreach ($row as $key => $value) {
            $values[preg_replace('/[^a-z0-9]/', '', strtolower((string) $key))] = $value;
        }

        $name = $this->text($values, 'fullname', 'name');
        $domain = self::domain($this->text($values, 'companydomain', 'input'));

        if ($name === null || $domain === null) {
            return null;
        }

        return [
            'domain' => $domain,
            'name' => $name,
            'title' => $this->text($values, 'title', 'headline'),
            'seniority' => $this->text($values, 'seniority'),
            'linkedin_url' => $this->text($values, 'linkedinurl'),
            'location' => $this->text($values, 'location'),
        ];
    }

    /**
     * The bare domain of a website address, so people can be matched to the
     * business they were looked up for.
     */
    public static function domain(?string $website): ?string
    {
        if ($website === null || trim($website) === '') {
            return null;
        }

        $website = trim($website);
        $host = parse_url(str_contains($website, '://') ? $website : 'https://'.$website, PHP_URL_HOST);

        return is_string($host) && $host !== '' ? preg_replace('/^www\./', '', strtolower($host)) : null;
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
}
