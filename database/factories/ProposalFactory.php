<?php

namespace Database\Factories;

use App\Enums\ProposalStatus;
use App\Models\Proposal;
use App\Models\Prospect;
use App\Models\Workspace;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Proposal>
 */
class ProposalFactory extends Factory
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
            'title' => 'Virtual tour proposal',
            'recipient_name' => fake()->name(),
            'recipient_email' => fake()->safeEmail(),
            'content' => [
                ...Proposal::EMPTY_CONTENT,
                'overview' => 'A 360° virtual tour so guests can look around before they book.',
                'scope' => ['Shoot up to 20 scenes', 'Add hotspots'],
                'deliverables' => ['Hosted virtual tour', 'Embed code for your website'],
                'payment_terms' => '50% deposit to book the shoot, balance on delivery.',
            ],
            'items' => [['name' => 'Standard virtual tour', 'description' => null, 'price_cents' => 150000]],
            'currency' => 'USD',
            'valid_until' => now()->addDays(14)->toDateString(),
        ];
    }

    /**
     * A proposal for one of the workspace's prospects.
     */
    public function forProspect(Prospect $prospect): static
    {
        return $this->state(fn (): array => ['workspace_id' => $prospect->workspace_id, 'prospect_id' => $prospect->id]);
    }

    /**
     * A proposal the business has received.
     */
    public function sent(): static
    {
        return $this->state(fn (): array => ['status' => ProposalStatus::Sent, 'sent_at' => now()]);
    }
}
