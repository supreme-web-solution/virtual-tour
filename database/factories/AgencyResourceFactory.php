<?php

namespace Database\Factories;

use App\Models\AgencyResource;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<AgencyResource>
 */
class AgencyResourceFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'category' => 'guide',
            'title' => fake()->sentence(4),
            'summary' => fake()->sentence(),
            'body' => fake()->paragraph(),
        ];
    }
}
