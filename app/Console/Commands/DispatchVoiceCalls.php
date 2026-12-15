<?php

namespace App\Console\Commands;

use App\Services\Voice\VoiceCallScheduler;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('voice:dispatch-due')]
#[Description('Queue the AI calls that are due on running call lists')]
class DispatchVoiceCalls extends Command
{
    /**
     * Execute the console command.
     */
    public function handle(VoiceCallScheduler $scheduler): int
    {
        $stats = $scheduler->dispatchDue();

        $this->info("Queued {$stats['queued']}, blocked {$stats['blocked']}, deferred {$stats['deferred']}.");

        return self::SUCCESS;
    }
}
