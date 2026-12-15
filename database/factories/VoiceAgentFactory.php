<?php

namespace Database\Factories;

use App\Models\VoiceAgent;
use App\Models\Workspace;
use App\Services\Voice\VoiceAgentTemplates;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<VoiceAgent>
 */
class VoiceAgentFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $template = VoiceAgentTemplates::get('tour_pitch');

        return [
            'workspace_id' => Workspace::factory(),
            'name' => fake()->firstName(),
            'business_name' => fake()->company(),
            'template' => 'tour_pitch',
            'objective' => $template['objective'],
            'opening_line' => $template['opening_line'],
            'qualification_questions' => $template['questions'],
            'status' => 'draft',
        ];
    }

    /** Published to the calling service, so it can place calls. */
    public function published(): static
    {
        return $this->state(fn () => [
            'status' => 'published',
            'version' => 1,
            'provider_llm_id' => 'llm_test',
            'provider_agent_id' => 'agent_test',
            'published_at' => now(),
        ]);
    }
}
