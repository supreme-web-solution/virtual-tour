<?php

namespace App\Jobs\Panorama;

use App\Exceptions\ProviderException;
use App\Models\AiGeneration;
use App\Services\AI\GenerationLifecycle;
use App\Services\Panorama\PanoramaService;
use DateTimeInterface;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\MaxAttemptsExceededException;
use Throwable;

/**
 * Sends a panorama request to the provider. The provider only runs a few
 * generations at once, so "busy" just means waiting for a turn: the job goes
 * back on the queue for up to two hours without logging an error. Other
 * transient errors are retried with backoff, a limited number of times.
 */
class SubmitPanoramaGeneration implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $maxExceptions = 8;

    public int $timeout = 60;

    public function __construct(public AiGeneration $generation)
    {
        $this->onQueue('panorama');
    }

    public function uniqueId(): string
    {
        return (string) $this->generation->id;
    }

    public function retryUntil(): DateTimeInterface
    {
        return now()->addHours(2);
    }

    /**
     * @return list<int>
     */
    public function backoff(): array
    {
        return [30, 60, 120, 240, 300, 600, 900];
    }

    public function handle(PanoramaService $panoramas): void
    {
        try {
            $panoramas->submit($this->generation);
        } catch (ProviderException $exception) {
            if ($exception->status !== 429) {
                throw $exception;
            }

            // Spread the waiting jobs out so they do not all knock at once.
            $this->release(random_int(45, 90));
        }
    }

    public function failed(?Throwable $exception): void
    {
        app(GenerationLifecycle::class)->fail(
            $this->generation,
            $exception instanceof MaxAttemptsExceededException
                ? 'The 360° service stayed busy for too long. Please try again.'
                : 'Could not submit the generation: '.($exception?->getMessage() ?? 'unknown error'),
        );
    }
}
