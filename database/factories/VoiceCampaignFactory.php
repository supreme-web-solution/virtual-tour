<?php

namespace Database\Factories;

use App\Models\VoiceAgent;
use App\Models\VoiceCampaign;
use App\Models\VoicePhoneNumber;
use App\Models\Workspace;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<VoiceCampaign>
 */
class VoiceCampaignFactory extends Factory
{
    /**
     * Define the model's default state: running, and open to calls at any hour.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'workspace_id' => Workspace::factory(),
            'agent_id' => fn (array $attributes) => VoiceAgent::factory()->published()->create(['workspace_id' => $attributes['workspace_id']])->id,
            'phone_number_id' => fn (array $attributes) => VoicePhoneNumber::factory()->create(['workspace_id' => $attributes['workspace_id']])->id,
            'name' => fake()->words(3, true),
            'status' => 'running',
            'timezone' => 'UTC',
            'calling_hours_start' => '00:00',
            'calling_hours_end' => '23:59',
            'calling_days' => [1, 2, 3, 4, 5, 6, 7],
            'max_concurrent' => 2,
            'daily_call_limit' => 100,
            'max_attempts' => 2,
            'retry_interval_minutes' => 240,
            'max_call_seconds' => 600,
        ];
    }
}
