<?php

namespace Database\Factories;

use App\Models\VoiceNumberOrder;
use App\Models\Workspace;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<VoiceNumberOrder>
 */
class VoiceNumberOrderFactory extends Factory
{
    /**
     * Define the model's default state: a UK number whose documents have not been sent yet.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'workspace_id' => Workspace::factory(),
            'country' => 'GB',
            'number_type' => 'local',
            'intent_id' => fn (array $attributes) => 'mapmatic-kyc-t'.$attributes['workspace_id'].'-'.fake()->unique()->uuid(),
            'verification_url' => 'https://verify.example.test/'.fake()->uuid(),
            'expires_at' => now()->addDays(7),
            'status' => VoiceNumberOrder::AWAITING_DOCUMENTS,
        ];
    }
}
