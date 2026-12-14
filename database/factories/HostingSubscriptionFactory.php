<?php

namespace Database\Factories;

use App\Models\Client;
use App\Models\HostingSubscription;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<HostingSubscription>
 */
class HostingSubscriptionFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'client_id' => Client::factory(),
            'workspace_id' => fn (array $attributes) => Client::whereKey($attributes['client_id'])->value('workspace_id'),
            'name' => 'Tour hosting',
            'price_cents' => 2500,
            'currency' => 'USD',
            'billing' => 'monthly',
            'next_renewal_on' => today()->addMonth(),
            'status' => 'active',
        ];
    }
}
