<?php

namespace App\Console\Commands;

use App\Services\Voice\VoiceNumberOrderService;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('voice:sync-number-orders')]
#[Description('Connect calling numbers whose identity check has been approved')]
class SyncVoiceNumberOrders extends Command
{
    /**
     * Execute the console command.
     */
    public function handle(VoiceNumberOrderService $orders): int
    {
        $this->info('Connected '.$orders->sync().' approved numbers.');

        return self::SUCCESS;
    }
}
