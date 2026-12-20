<?php

namespace App\Console\Commands;

use App\Services\Platform\ProviderHealth;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('providers:check')]
#[Description('Test every outside service and record its status and balance')]
class CheckProviders extends Command
{
    public function handle(ProviderHealth $health): int
    {
        $health->refreshAll();
        $this->info('Provider checks recorded.');

        return self::SUCCESS;
    }
}
