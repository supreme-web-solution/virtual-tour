<?php

use App\Enums\ProspectSource;
use App\Models\Prospect;
use App\Models\ProspectSearch;
use App\Models\User;
use App\Services\Agency\Discovery\AgentDiscovery;
use App\Services\Agency\Discovery\AgentFinder;
use App\Services\Agency\Discovery\AgentResult;
use Illuminate\Support\Facades\Http;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->owner = User::factory()->withWorkspace()->create();
    $this->workspace = $this->owner->currentWorkspace;
    app()->bind(AgentFinder::class, fn (): AgentFinder => new AgentFinder('test-key', 'https://api.mindcase.test/v1'));
});

/** Agent rows as the provider sends them, with headings or camelCase keys. */
function agentRows(): array
{
    return [
        ['Agent ID' => 'a1', 'Agent Name' => 'Dana Reyes', 'Brokerage' => 'Lone Star Realty', 'Title' => 'Broker', 'Team Name' => 'Reyes Group', 'Phone' => '512-555-0100', 'Email' => 'dana@lonestar.test', 'Website' => 'https://dana.test', 'Profile URL' => 'https://www.zillow.test/profile/dana', 'Rating' => '4.9', 'Reviews' => 120, 'Sales Last 12 Months' => 31, 'City' => 'Austin', 'Service Areas' => ['Austin', 'Round Rock']],
        ['agentId' => 'a2', 'agentName' => 'Sam Cole', 'brokerage' => 'Cole & Co', 'phone' => '512-555-0101', 'email' => null, 'city' => 'Austin'],
        ['agentId' => 'a3', 'agentName' => 'Pat Fox', 'email' => 'no-reply@sentry.io'],
        ['Agent Name' => 'No id'],
    ];
}

function fakeAgents(?array $rows = null): void
{
    Http::fake(['api.mindcase.test/v1/data/zillow/agents/run*' => Http::response(['job_id' => 'job-1', 'status' => 'completed', 'data' => $rows ?? agentRows()])]);
}

test('a search keeps the agents that can be reached and shows them on its own page', function () {
    fakeAgents();

    $this->actingAs($this->owner)->post(route('agent-finder.store'), ['location' => 'Austin, TX', 'max_results' => 50, 'contact' => 'email'])
        ->assertRedirect(route('agent-finder.index', ['search' => ProspectSearch::sole()->ulid]));

    $search = ProspectSearch::sole();
    expect($search->provider)->toBe(AgentDiscovery::PROVIDER)
        ->and($search->status)->toBe(ProspectSearch::COMPLETED)
        ->and(array_column($search->results, 'name'))->toBe(['Dana Reyes'])
        ->and($search->results[0])->toMatchArray(['brokerage' => 'Lone Star Realty', 'email' => 'dana@lonestar.test', 'rating' => 4.9, 'sales_last_year' => 31, 'service_areas' => 'Austin, Round Rock']);

    Http::assertSent(fn ($request) => $request['params'] === ['location' => 'Austin, TX', 'maxResults' => 50]);

    $this->actingAs($this->owner)->get(route('agent-finder.index'))
        ->assertInertia(fn (Assert $page) => $page->component('agent-finder/Index')->has('selected.results', 1)->where('available', true));

    // Business search does not list agent searches.
    $this->get(route('discover.index'))->assertInertia(fn (Assert $page) => $page->has('searches', 0)->where('selected', null));
});

test('contact filter any keeps agents with a phone but no email', function () {
    fakeAgents();

    $this->actingAs($this->owner)->post(route('agent-finder.store'), ['location' => 'Austin, TX', 'max_results' => 20, 'contact' => 'any']);

    expect(array_column(ProspectSearch::sole()->results, 'name'))->toBe(['Dana Reyes', 'Sam Cole', 'Pat Fox']);
});

test('chosen agents become prospects once', function () {
    fakeAgents();
    $this->actingAs($this->owner)->post(route('agent-finder.store'), ['location' => 'Austin, TX', 'max_results' => 20, 'contact' => 'any']);
    $search = ProspectSearch::sole();

    $this->post(route('agent-finder.add', $search), ['ids' => ['a1', 'a2']])->assertRedirect();
    $this->post(route('agent-finder.add', $search), ['ids' => ['a1', 'a3']])->assertRedirect();

    $dana = Prospect::where('name', 'Dana Reyes')->sole();
    expect(Prospect::count())->toBe(3)
        ->and($dana->email)->toBe('dana@lonestar.test')
        ->and($dana->category)->toBe('real_estate')
        ->and($dana->source)->toBe(ProspectSource::Discovery)
        ->and($dana->source_ref)->toBe('agent:a1')
        ->and($dana->notes)->toContain('Broker at Lone Star Realty')->toContain('Serves: Austin, Round Rock')
        ->and($search->fresh()->added_count)->toBe(3);

    $this->get(route('agent-finder.index'))->assertInertia(fn (Assert $page) => $page->where('selected.existing', ['a1', 'a2', 'a3']));
});

test('a longer search is checked on until the provider has the agents', function () {
    Http::fake([
        'api.mindcase.test/v1/data/zillow/agents/run*' => Http::response(['job_id' => 'job-5', 'status' => 'running']),
        'api.mindcase.test/v1/jobs/job-5/results' => Http::response(['status' => 'completed', 'data' => agentRows()]),
    ]);
    $search = ProspectSearch::factory()->create(['workspace_id' => $this->workspace->id, 'provider' => AgentDiscovery::PROVIDER, 'status' => ProspectSearch::QUEUED, 'results' => null, 'filters' => ['max_results' => 20, 'contact' => 'email']]);
    $discovery = app(AgentDiscovery::class);

    expect($discovery->run($search))->toBeTrue()
        ->and($search->fresh()->provider_job_id)->toBe('job-5')
        ->and($discovery->run($search))->toBeFalse()
        ->and($search->fresh()->status)->toBe(ProspectSearch::COMPLETED)
        ->and($search->fresh()->results_count)->toBe(1);
});

test('failures are explained without naming the provider', function () {
    Http::fake([
        'api.mindcase.test/v1/data/*' => Http::sequence()
            ->push(['status' => 'failed', 'error' => 'Please provide a valid location'])
            ->push(['status' => 'rejected_balance']),
    ]);
    $finder = app(AgentFinder::class);

    $badLocation = $finder->start('Nowhere', 20);
    $noBalance = $finder->start('Austin', 20);

    expect($badLocation->status)->toBe(AgentResult::FAILED)
        ->and($badLocation->error)->toContain('location was not recognised')
        ->and($noBalance->error)->toBe('Agent search is unavailable right now. Please try again later.')
        ->and($noBalance->error)->not->toContain('Mindcase');
});

test('another workspace is kept out', function () {
    fakeAgents();
    $this->actingAs($this->owner)->post(route('agent-finder.store'), ['location' => 'Austin, TX', 'max_results' => 20, 'contact' => 'any']);
    $search = ProspectSearch::sole();

    $this->actingAs(User::factory()->withWorkspace()->create());
    $this->post(route('agent-finder.add', $search), ['ids' => ['a1']])->assertNotFound();
    $this->delete(route('agent-finder.destroy', $search))->assertNotFound();

    expect(Prospect::count())->toBe(0)->and(ProspectSearch::count())->toBe(1);
});

test('a search needs a place and a valid size', function () {
    fakeAgents();

    $this->actingAs($this->owner)->post(route('agent-finder.store'), ['location' => '', 'max_results' => 7, 'contact' => 'fax'])
        ->assertSessionHasErrors(['location', 'max_results', 'contact']);

    expect(ProspectSearch::count())->toBe(0);
});

test('search is unavailable without a provider key', function () {
    app()->bind(AgentFinder::class, fn (): AgentFinder => new AgentFinder(null, 'https://api.mindcase.test/v1'));

    $this->actingAs($this->owner)->post(route('agent-finder.store'), ['location' => 'Austin, TX', 'max_results' => 20, 'contact' => 'any'])
        ->assertSessionHasErrors('location');
    $this->get(route('agent-finder.index'))->assertInertia(fn (Assert $page) => $page->where('available', false));
});
