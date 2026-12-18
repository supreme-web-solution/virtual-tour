<?php

namespace App\Jobs\Agency;

use App\Models\ProspectSearch;
use App\Services\Agency\Discovery\AgentDiscovery;
use DateTimeInterface;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

/**
 * Run one agent search: start it with the provider, then come back every few
 * seconds until the provider has the results.
 */
class RunAgentSearch implements ShouldBeUnique, ShouldQueue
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
        return now()->addMinutes(20);
    }

    public function handle(AgentDiscovery $discovery): void
    {
        if ($discovery->run($this->search)) {
            $this->release(self::POLL_DELAY);
        }
    }

    public function failed(?Throwable $exception): void
    {
        app(AgentDiscovery::class)->fail($this->search, __('The search took too long or could not be finished. Please try again.'));
    }
}
