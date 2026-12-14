<?php

namespace Database\Factories;

use App\Enums\PackageBilling;
use App\Models\ServicePackage;
use App\Models\Workspace;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ServicePackage>
 */
class ServicePackageFactory extends Factory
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
            'name' => fake()->randomElement(['Starter', 'Professional', 'Premium']).' tour',
            'description' => fake()->sentence(),
            'price_cents' => fake()->numberBetween(100, 2000) * 100,
            'currency' => 'USD',
            'billing' => PackageBilling::OneOff,
            'scenes' => fake()->numberBetween(5, 40),
            'delivery_days' => 7,
            'hosting_months' => 12,
        ];
    }

    public function hidden(): static
    {
        return $this->state(fn (array $attributes) => ['is_active' => false]);
    }
}
