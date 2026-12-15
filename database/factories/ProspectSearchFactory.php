<?php

namespace Database\Factories;

use App\Models\ProspectSearch;
use App\Models\Workspace;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ProspectSearch>
 */
class ProspectSearchFactory extends Factory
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
            'category' => 'hotels',
            'location' => 'Austin, United States',
            'filters' => [],
            'provider' => 'mindcase',
            'status' => ProspectSearch::COMPLETED,
            'results' => [],
            'completed_at' => now(),
        ];
    }

    /**
     * A search that has results to review.
     *
     * @param  list<array<string, mixed>>  $results
     */
    public function withResults(array $results): static
    {
        return $this->state(fn (): array => ['results' => $results, 'results_count' => count($results)]);
    }
}
