<?php

namespace Database\Factories;

use App\Models\VoiceContact;
use App\Models\Workspace;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<VoiceContact>
 */
class VoiceContactFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'workspace_id' => Workspace::factory(),
            'name' => fake()->company(),
            'phone_e164' => '+1'.fake()->unique()->numerify('2#########'),
        ];
    }
}
