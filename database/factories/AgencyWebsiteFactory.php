<?php

namespace Database\Factories;

use App\Enums\WebsiteTemplate;
use App\Models\AgencyWebsite;
use App\Models\Workspace;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<AgencyWebsite>
 */
class AgencyWebsiteFactory extends Factory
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
            'template' => WebsiteTemplate::Modern,
            'font' => 'sans',
            'content' => null,
        ];
    }

    public function published(): static
    {
        return $this->state(fn (array $attributes) => ['published_at' => now()]);
    }
}
