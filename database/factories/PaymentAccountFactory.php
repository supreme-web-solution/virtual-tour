<?php

namespace Database\Factories;

use App\Enums\PaymentProvider;
use App\Models\PaymentAccount;
use App\Models\Workspace;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<PaymentAccount>
 */
class PaymentAccountFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'workspace_id' => Workspace::factory(),
            'provider' => PaymentProvider::Stripe,
            'credentials' => ['secret_key' => 'sk_test_'.Str::random(24)],
            'webhook_key' => Str::random(40),
            'enabled' => true,
        ];
    }
}
