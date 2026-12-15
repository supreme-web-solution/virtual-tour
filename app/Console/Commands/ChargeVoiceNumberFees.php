<?php

namespace App\Console\Commands;

use App\Models\VoicePhoneNumber;
use App\Services\Voice\VoiceCredits;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('voice:charge-number-fees')]
#[Description('Charge the monthly credit fee for active calling numbers')]
class ChargeVoiceNumberFees extends Command
{
    /**
     * Execute the console command.
     */
    public function handle(VoiceCredits $credits): int
    {
        $charged = 0;
        VoicePhoneNumber::query()->where('status', 'active')->where('shared', false)->chunkById(200, function ($numbers) use ($credits, &$charged) {
            foreach ($numbers as $number) {
                $charged += $credits->chargeNumberFee($number) > 0 ? 1 : 0;
            }
        });

        $this->info("Charged {$charged} numbers.");

        return self::SUCCESS;
    }
}
