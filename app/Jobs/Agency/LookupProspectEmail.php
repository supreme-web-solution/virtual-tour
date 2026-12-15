<?php

namespace App\Jobs\Agency;

use App\Models\Prospect;
use App\Services\Agency\Discovery\WebsiteEmailLookup;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

/**
 * Looks for a prospect's public email on its Google Maps listing, then on its
 * website, and saves it when one is found.
 */
class LookupProspectEmail implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    /** Stays under the queue's retry window. */
    public int $timeout = 100;

    public int $tries = 1;

    public function __construct(public Prospect $prospect) {}

    public function uniqueId(): string
    {
        return (string) $this->prospect->id;
    }

    public function uniqueFor(): int
    {
        return 150;
    }

    public function handle(WebsiteEmailLookup $lookup): void
    {
        $prospect = $this->prospect->fresh() ?? $this->prospect;

        if ($prospect->email_lookup_status !== 'queued') {
            return;
        }

        if (filled($prospect->email)) {
            $prospect->forceFill(['email_lookup_status' => 'idle', 'email_lookup_empty' => false])->save();

            return;
        }

        try {
            $email = $lookup->find($prospect->maps_url, $prospect->website);
        } catch (Throwable) {
            $prospect->forceFill(['email_lookup_status' => 'failed'])->save();

            return;
        }

        $prospect->forceFill([
            'email' => $email,
            'email_lookup_empty' => $email === null,
            'email_lookup_status' => 'idle',
        ])->save();
    }

    public function failed(?Throwable $exception): void
    {
        $this->prospect->forceFill(['email_lookup_status' => 'failed'])->save();
    }
}
