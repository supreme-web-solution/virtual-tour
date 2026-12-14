<?php

namespace Database\Factories;

use App\Models\WebsiteEnquiry;
use App\Models\Workspace;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<WebsiteEnquiry>
 */
class WebsiteEnquiryFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'workspace_id' => Workspace::factory(),
            'kind' => 'contact',
            'name' => fake()->name(),
            'email' => fake()->safeEmail(),
            'message' => fake()->sentence(),
        ];
    }
}
