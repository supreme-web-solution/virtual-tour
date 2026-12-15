<?php

namespace Database\Factories;

use App\Models\VoicePhoneNumber;
use App\Models\Workspace;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<VoicePhoneNumber>
 */
class VoicePhoneNumberFactory extends Factory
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
            'e164' => '+1512'.fake()->unique()->numerify('#######'),
            'zernio_number_id' => fake()->unique()->uuid(),
            'status' => 'active',
        ];
    }
}
