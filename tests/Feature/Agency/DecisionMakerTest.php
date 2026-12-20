<?php

use App\Contracts\Agency\BusinessFinder;
use App\Models\Prospect;
use App\Models\ProspectSearch;
use App\Models\User;
use App\Services\Agency\Discovery\DecisionMakerDiscovery;
use App\Services\Agency\Discovery\FoundBusiness;
use App\Services\Agency\Discovery\PeopleFinder;
use App\Services\Agency\Discovery\PeopleResult;
use Illuminate\Support\Facades\Http;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Fakes\FakeBusinessFinder;

beforeEach(function () {
    $this->owner = User::factory()->withWorkspace()->create();
    $this->workspace = $this->owner->currentWorkspace;
    app()->bind(PeopleFinder::class, fn (): PeopleFinder => new PeopleFinder('test-key', 'https://api.mindcase.test/v1'));
});

function hotelFound(string $id, ?string $website): FoundBusiness
{
    return new FoundBusiness(
        placeId: $id,
        name: "Hotel {$id}",
        address: '1 Main St, Austin',
        city: 'Austin',
        country: 'United States',
        phone: "+1 512 555 000{$id}",
        email: "frontdesk@{$id}.test",
        website: $website,
        mapsUrl: "https://maps.google.com/?cid={$id}",
        rating: 4.5,
        reviewsCount: 120,
        type: 'Hotel',
    );
}

function peopleRows(): array
{
    return [
        ['Company Domain' => 'a.test', 'Full Name' => 'Dana Reyes', 'Title' => 'Owner', 'Seniority' => 'Owner', 'LinkedIn URL' => 'https://www.linkedin.com/in/dana-reyes', 'Location' => 'Austin'],
        ['companyDomain' => 'www.a.test', 'fullName' => 'Sam Cole', 'title' => 'General Manager'],
        ['companyDomain' => 'unknown.test', 'fullName' => 'Not Ours', 'title' => 'CEO'],
        ['companyDomain' => 'a.test', 'title' => 'No name'],
    ];
}

function decisionSearch(array $overrides = []): array
{
    return ['terms' => [['keyword' => 'hotels', 'category' => 'hotels']], 'location' => 'Downtown, Austin', 'max_results' => 20, 'people_per_company' => 3, ...$overrides];
}

function findHotels(array $businesses): void
{
    app()->instance(BusinessFinder::class, new FakeBusinessFinder([FakeBusinessFinder::completed($businesses)]));
}

test('a search finds businesses with a website, then the people who run them', function () {
    findHotels([hotelFound('a', 'https://a.test'), hotelFound('b', 'https://www.b.test'), hotelFound('c', null)]);
    Http::fake(['api.mindcase.test/v1/data/companies/decision-makers/run*' => Http::response(['job_id' => 'job-1', 'status' => 'completed', 'data' => peopleRows()])]);

    $this->actingAs($this->owner)->post(route('decision-makers.store'), decisionSearch())
        ->assertRedirect(route('decision-makers.index', ['search' => ProspectSearch::sole()->ulid]));

    $search = ProspectSearch::sole();
    expect($search->provider)->toBe(DecisionMakerDiscovery::PROVIDER)
        ->and($search->status)->toBe(ProspectSearch::COMPLETED)
        ->and(array_column($search->results, 'place_id'))->toBe(['a'])
        ->and(array_column($search->results[0]['people'], 'name'))->toBe(['Dana Reyes', 'Sam Cole'])
        ->and($search->results[0]['people'][0])->toMatchArray(['title' => 'Owner', 'linkedin_url' => 'https://www.linkedin.com/in/dana-reyes']);

    Http::assertSent(fn ($request) => $request['params'] === ['companies' => ['https://a.test', 'https://www.b.test'], 'maxPeople' => 3]);

    $this->get(route('decision-makers.index'))
        ->assertInertia(fn (Assert $page) => $page->component('decision-makers/Index')->has('selected.results', 1)->where('available', true));

    // The business finder does not list these searches.
    $this->get(route('discover.index'))->assertInertia(fn (Assert $page) => $page->has('searches', 0)->where('selected', null));
});

test('chosen businesses become prospects with their people named, once', function () {
    findHotels([hotelFound('a', 'https://a.test')]);
    Http::fake(['api.mindcase.test/v1/data/companies/decision-makers/run*' => Http::response(['status' => 'completed', 'data' => peopleRows()])]);
    $this->actingAs($this->owner)->post(route('decision-makers.store'), decisionSearch());
    $search = ProspectSearch::sole();

    $this->post(route('decision-makers.add', $search), ['place_ids' => ['a']])->assertRedirect();
    $this->post(route('decision-makers.add', $search), ['place_ids' => ['a']])->assertRedirect();

    $prospect = Prospect::sole();
    expect($prospect->name)->toBe('Hotel a')
        ->and($prospect->contact_name)->toBe('Dana Reyes')
        ->and($prospect->email)->toBe('frontdesk@a.test')
        ->and($prospect->notes)->toContain('- Dana Reyes, Owner (https://www.linkedin.com/in/dana-reyes)')->toContain('- Sam Cole, General Manager')
        ->and($search->fresh()->added_count)->toBe(1);

    $this->get(route('decision-makers.index'))->assertInertia(fn (Assert $page) => $page->where('selected.existing', ['a']));
});

test('a slow people lookup is checked on until it finishes', function () {
    findHotels([hotelFound('a', 'https://a.test')]);
    Http::fake([
        'api.mindcase.test/v1/data/companies/decision-makers/run*' => Http::response(['job_id' => 'job-9', 'status' => 'running']),
        'api.mindcase.test/v1/jobs/job-9/results' => Http::response(['status' => 'completed', 'data' => peopleRows()]),
    ]);
    $search = ProspectSearch::factory()->create(['workspace_id' => $this->workspace->id, 'provider' => DecisionMakerDiscovery::PROVIDER, 'status' => ProspectSearch::QUEUED, 'results' => null, 'category' => 'hotels', 'filters' => ['max_results' => 20, 'website' => 'with', 'terms' => [['keyword' => 'hotels', 'category' => 'hotels']], 'people_per_company' => 3, 'stage' => 'companies']]);
    $discovery = app(DecisionMakerDiscovery::class);

    expect($discovery->run($search))->toBeTrue()
        ->and($search->fresh()->status)->toBe(ProspectSearch::RUNNING)
        ->and($search->fresh()->filters['stage'])->toBe('people')
        ->and($search->fresh()->provider_job_id)->toBe('job-9')
        ->and($discovery->run($search))->toBeFalse()
        ->and($search->fresh()->status)->toBe(ProspectSearch::COMPLETED)
        ->and($search->fresh()->results_count)->toBe(1);
});

test('a failed people lookup is explained without naming the provider', function () {
    findHotels([hotelFound('a', 'https://a.test')]);
    Http::fake(['api.mindcase.test/v1/data/companies/decision-makers/run*' => Http::response(['status' => 'rejected_balance'])]);

    $this->actingAs($this->owner)->post(route('decision-makers.store'), decisionSearch());

    $search = ProspectSearch::sole();
    expect($search->status)->toBe(ProspectSearch::FAILED)
        ->and($search->error)->toContain('could not be looked up')
        ->and($search->error)->not->toContain('Mindcase');
});

test('a search with no businesses ends without looking anyone up', function () {
    findHotels([hotelFound('c', null)]);
    Http::fake();

    $this->actingAs($this->owner)->post(route('decision-makers.store'), decisionSearch());

    expect(ProspectSearch::sole()->status)->toBe(ProspectSearch::COMPLETED)
        ->and(ProspectSearch::sole()->results_count)->toBe(0);
    Http::assertNothingSent();
});

test('people are matched to their business by domain', function () {
    $finder = app(PeopleFinder::class);
    Http::fake(['api.mindcase.test/v1/data/*' => Http::response(['status' => 'failed', 'error' => 'boom'])]);

    expect(PeopleFinder::domain('https://www.Example.com/about'))->toBe('example.com')
        ->and(PeopleFinder::domain('example.com'))->toBe('example.com')
        ->and(PeopleFinder::domain(' '))->toBeNull()
        ->and($finder->start(['https://a.test'], 3)->status)->toBe(PeopleResult::FAILED);
});

test('another workspace is kept out and bad input is refused', function () {
    findHotels([hotelFound('a', 'https://a.test')]);
    Http::fake(['api.mindcase.test/v1/data/companies/decision-makers/run*' => Http::response(['status' => 'completed', 'data' => peopleRows()])]);
    $this->actingAs($this->owner)->post(route('decision-makers.store'), decisionSearch());
    $search = ProspectSearch::sole();

    $this->post(route('decision-makers.store'), decisionSearch(['terms' => [], 'location' => '', 'max_results' => 7, 'people_per_company' => 9]))
        ->assertSessionHasErrors(['terms', 'location', 'max_results', 'people_per_company']);

    $this->actingAs(User::factory()->withWorkspace()->create());
    $this->post(route('decision-makers.add', $search), ['place_ids' => ['a']])->assertNotFound();
    $this->delete(route('decision-makers.destroy', $search))->assertNotFound();

    expect(Prospect::count())->toBe(0)->and(ProspectSearch::count())->toBe(1);
});

test('search is unavailable without a provider key', function () {
    app()->bind(PeopleFinder::class, fn (): PeopleFinder => new PeopleFinder(null, 'https://api.mindcase.test/v1'));
    findHotels([hotelFound('a', 'https://a.test')]);

    $this->actingAs($this->owner)->post(route('decision-makers.store'), decisionSearch())->assertSessionHasErrors('location');
    $this->get(route('decision-makers.index'))->assertInertia(fn (Assert $page) => $page->where('available', false));
});
