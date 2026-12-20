<?php

namespace Database\Factories;

use App\Models\ProviderEvent;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ProviderEvent>
 */
class ProviderEventFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'provider' => 'openai',
            'kind' => ProviderEvent::CREDIT,
            'message' => 'The account has run out of credit.',
            'source' => 'Photo analysis',
            'occurred_at' => now(),
        ];
    }
}
