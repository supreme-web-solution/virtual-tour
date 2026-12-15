<?php

namespace App\Console\Commands;

use App\Services\Voice\VoiceCallSync;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('voice:sync-calls')]
#[Description('Fetch results of recent AI calls from the voice provider')]
class SyncVoiceCalls extends Command
{
    /**
     * Execute the console command.
     */
    public function handle(VoiceCallSync $sync): int
    {
        $this->info('Applied '.$sync->syncPending().' call updates.');

        return self::SUCCESS;
    }
}
