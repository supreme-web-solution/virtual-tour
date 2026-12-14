<?php

namespace Database\Factories;

use App\Models\Client;
use App\Models\Invoice;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Invoice>
 */
class InvoiceFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'client_id' => Client::factory(),
            'workspace_id' => fn (array $attributes) => Client::whereKey($attributes['client_id'])->value('workspace_id'),
            'number' => 'INV-'.fake()->unique()->numberBetween(1000, 999999),
            'token' => Str::random(40),
            'items' => [['description' => 'Virtual tour', 'quantity' => 1, 'unit_cents' => 50000]],
            'total_cents' => 50000,
            'currency' => 'USD',
            'status' => 'open',
            'due_on' => today()->addDays(7),
        ];
    }
}
