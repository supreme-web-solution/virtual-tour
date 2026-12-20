<?php

namespace Database\Factories;

use App\Models\ProviderCheck;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ProviderCheck>
 */
class ProviderCheckFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'provider' => fake()->unique()->word(),
            'state' => 'ok',
            'message' => 'Connected. The key was accepted.',
            'checked_at' => now(),
        ];
    }
}
