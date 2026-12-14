<?php

namespace Database\Factories;

use App\Enums\ActivityType;
use App\Models\CrmActivity;
use App\Models\Prospect;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<CrmActivity>
 */
class CrmActivityFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'prospect_id' => Prospect::factory(),
            'workspace_id' => fn (array $attributes) => Prospect::whereKey($attributes['prospect_id'])->value('workspace_id'),
            'type' => ActivityType::Note,
            'body' => fake()->sentence(),
            'occurred_at' => now(),
        ];
    }
}
