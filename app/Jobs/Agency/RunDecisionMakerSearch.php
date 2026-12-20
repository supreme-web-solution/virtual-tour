<?php

namespace App\Jobs\Agency;

use App\Models\ProspectSearch;
use App\Services\Agency\Discovery\DecisionMakerDiscovery;
use DateTimeInterface;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

/**
 * Run one decision maker search: find the businesses, then their people,
 * coming back every few seconds until the provider has each result.
 */
class RunDecisionMakerSearch implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public const POLL_DELAY = 10;

    public int $timeout = 90;

    public int $maxExceptions = 3;

    /** @var list<int> */
    public array $backoff = [10, 30, 60];

    public function __construct(public ProspectSearch $search) {}

    public function uniqueId(): string
    {
        return (string) $this->search->id;
    }

    public function retryUntil(): DateTimeInterface
    {
        return now()->addMinutes(30);
    }

    public function handle(DecisionMakerDiscovery $discovery): void
    {
        if ($discovery->run($this->search)) {
            $this->release(self::POLL_DELAY);
        }
    }

    public function failed(?Throwable $exception): void
    {
        app(DecisionMakerDiscovery::class)->fail($this->search, __('The search took too long or could not be finished. Please try again.'));
    }
}
