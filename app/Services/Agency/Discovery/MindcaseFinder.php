<?php

namespace App\Services\Agency\Discovery;

use App\Contracts\Agency\BusinessFinder;
use App\Services\Platform\ProviderHealth;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * Business search through Mindcase's Google Maps places agent, the same
 * provider MapMatic uses. A run waits up to 45 seconds for results; longer
 * searches return a job id to check on.
 */
class MindcaseFinder implements BusinessFinder
{
    /**
     * Seconds Mindcase may hold a run request open before returning a job id.
     */
    public const WAIT_TIMEOUT = 45;

    public function __construct(
        protected ?string $apiKey,
        protected string $baseUrl,
    ) {}

    public function name(): string
    {
        return 'mindcase';
    }

    public function isConfigured(): bool
    {
        return filled($this->apiKey);
    }

    public function start(BusinessQuery $query): FinderResult
    {
        $response = $this->client()
            ->timeout(self::WAIT_TIMEOUT + 10)
            ->post('data/google-maps/places/run?wait=true&wait_timeout='.self::WAIT_TIMEOUT, [
                'params' => array_filter([
                    'keywords' => $query->keyword,
                    'location' => $query->location,
                    'maxResults' => $query->maxResults,
                    'websiteFilter' => match ($query->website) {
                        'with' => 'withWebsite',
                        'without' => 'withoutWebsite',
                        default => 'allPlaces',
                    },
                    'minimumRating' => $this->ratingOption($query->minRating),
                ], fn ($value): bool => $value !== null),
            ])
            ->throw();

        return $this->toResult((array) $response->json());
    }

    public function poll(string $jobId): FinderResult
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
    protected function toResult(array $payload): FinderResult
    {
        $status = $payload['status'] ?? null;
        $jobId = isset($payload['job_id']) ? (string) $payload['job_id'] : null;

        if ($status === 'completed' && ! ($payload['truncated'] ?? false)) {
            $businesses = [];

            foreach ((array) ($payload['data'] ?? []) as $row) {
                if (is_array($row) && ($business = $this->business($row)) !== null) {
                    $businesses[$business->placeId] = $business;
                }
            }

            return new FinderResult(FinderResult::COMPLETED, $jobId, array_values($businesses));
        }

        if ($status === 'rejected_balance') {
            app(ProviderHealth::class)->report('mindcase', 402, 'rejected_balance', 'Find businesses');
        }

        if (in_array($status, ['failed', 'cancelled', 'rejected_balance'], true)) {
            $raw = trim((string) ($payload['error'] ?? ''));

            return new FinderResult(
                status: FinderResult::FAILED,
                jobId: $jobId,
                error: $this->userError((string) $status, $raw),
                detail: $status === 'rejected_balance' ? 'Mindcase wallet balance is too low (rejected_balance).' : ($raw ?: "Mindcase status: {$status}"),
            );
        }

        return new FinderResult(FinderResult::RUNNING, $jobId);
    }

    /**
     * A Google Maps place row from Mindcase (camelCase API keys or export-style
     * headings). Permanently closed places are left out.
     *
     * @param  array<string, mixed>  $row
     */
    protected function business(array $row): ?FoundBusiness
    {
        $placeId = $this->string($row, 'placeId', 'Place ID', 'place_id');
        $name = $this->string($row, 'businessName', 'Business Name', 'name');

        if ($placeId === null || $name === null || filter_var($this->value($row, 'permanentlyClosed', 'Permanently Closed'), FILTER_VALIDATE_BOOL)) {
            return null;
        }

        $rating = $this->value($row, 'rating', 'Rating');
        $reviews = $this->value($row, 'reviews', 'Reviews');

        $latitude = $this->value($row, 'latitude', 'Latitude');
        $longitude = $this->value($row, 'longitude', 'Longitude');

        return new FoundBusiness(
            placeId: $placeId,
            name: $name,
            address: $this->string($row, 'address', 'Address'),
            city: $this->string($row, 'city', 'City'),
            country: $this->string($row, 'country', 'Country'),
            phone: $this->string($row, 'phone', 'Phone'),
            email: $this->firstEmail($this->value($row, 'emails', 'Emails', 'email', 'Email')),
            website: $this->string($row, 'website', 'Website'),
            mapsUrl: $this->string($row, 'placeUrl', 'Place URL', 'maps_url'),
            rating: is_numeric($rating) ? round((float) $rating, 1) : null,
            reviewsCount: is_numeric($reviews) ? (int) $reviews : null,
            type: $this->string($row, 'category', 'Category'),
            latitude: is_numeric($latitude) ? (float) $latitude : null,
            longitude: is_numeric($longitude) ? (float) $longitude : null,
        );
    }

    /**
     * Wording safe for agencies. Provider billing problems are ours, not theirs.
     */
    protected function userError(string $status, string $raw): string
    {
        if ($status === 'rejected_balance') {
            return __('Business search is unavailable right now. Please try again later.');
        }

        $normalised = strtolower($raw);

        if (str_contains($normalised, 'valid location') || str_contains($normalised, 'location was not recognized')
            || str_contains($normalised, 'invalid location') || str_contains($normalised, 'location not found')) {
            return __('That location was not recognised. Use a city or area, such as "Downtown, Austin", rather than a street address, then search again.');
        }

        return __('The search could not be completed. Please try again.');
    }

    protected function ratingOption(?float $rating): ?string
    {
        return match ($rating) {
            2.0 => 'two',
            2.5 => 'twoAndHalf',
            3.0 => 'three',
            3.5 => 'threeAndHalf',
            4.0 => 'four',
            4.5 => 'fourAndHalf',
            default => null,
        };
    }

    /**
     * @param  array<string, mixed>  $row
     */
    protected function value(array $row, string ...$keys): mixed
    {
        foreach ($keys as $key) {
            if (array_key_exists($key, $row) && $row[$key] !== null && $row[$key] !== '') {
                return $row[$key];
            }
        }

        return null;
    }

    /**
     * @param  array<string, mixed>  $row
     */
    protected function string(array $row, string ...$keys): ?string
    {
        $value = $this->value($row, ...$keys);

        return is_string($value) && trim($value) !== '' ? trim($value) : null;
    }

    protected function firstEmail(mixed $value): ?string
    {
        if (is_string($value)) {
            $decoded = json_decode($value, true);
            $value = is_array($decoded) ? $decoded : (preg_split('/[;,|]/', $value) ?: []);
        }

        foreach ((array) $value as $candidate) {
            if (is_string($candidate) && ContactEmail::isReal(trim($candidate))) {
                return trim($candidate);
            }
        }

        return null;
    }
}
