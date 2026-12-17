<?php

use App\Contracts\Agency\BusinessFinder;
use App\Enums\ProspectSource;
use App\Enums\WorkspaceRole;
use App\Models\Plan;
use App\Models\Prospect;
use App\Models\ProspectSearch;
use App\Models\User;
use App\Services\Agency\Discovery\BusinessQuery;
use App\Services\Agency\Discovery\ContactEmail;
use App\Services\Agency\Discovery\FinderResult;
use App\Services\Agency\Discovery\FoundBusiness;
use App\Services\Agency\Discovery\MindcaseFinder;
use App\Services\Agency\Discovery\ProspectDiscovery;
use App\Services\Billing\EntitlementService;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Http\Client\RequestException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Fakes\FakeBusinessFinder;

beforeEach(function () {
    $this->owner = User::factory()->withWorkspace()->create();
    $this->workspace = $this->owner->currentWorkspace;
    $this->workspace->forceFill(['agency_profile' => ['markets' => ['hotels'], 'city' => 'Austin', 'country' => 'United States']])->save();
});

function business(string $id, array $overrides = []): FoundBusiness
{
    return new FoundBusiness(...[
        'placeId' => $id,
        'name' => "Hotel {$id}",
        'address' => '1 Main St, Austin, United States',
        'city' => 'Austin',
        'country' => 'United States',
        'phone' => "+1 512 1 000 {$id}",
        'email' => "frontdesk@{$id}.test",
        'website' => "https://{$id}.test",
        'mapsUrl' => "https://maps.google.com/?cid={$id}",
        'rating' => 4.5,
        'reviewsCount' => 120,
        'type' => 'Hotel',
        ...$overrides,
    ]);
}

/**
 * @param  list<FinderResult|Throwable>  $responses
 */
function finder(array $responses, bool $configured = true): FakeBusinessFinder
{
    $finder = new FakeBusinessFinder($responses, $configured);
    app()->instance(BusinessFinder::class, $finder);

    return $finder;
}

function searchFor(array $overrides = []): array
{
    return ['category' => 'hotels', 'location' => 'Downtown, Austin', 'website' => 'any', 'max_results' => 20, ...$overrides];
}

test('a search that finishes straight away keeps the results that pass the filters', function () {
    $finder = finder([FakeBusinessFinder::completed([
        business('a'),
        business('b', ['website' => null]),
        business('c', ['reviewsCount' => 3]),
        business('d', ['closed' => true]),
    ])]);

    $this->actingAs($this->owner)->post(route('discover.store'), searchFor(['min_rating' => '4', 'min_reviews' => 10, 'max_results' => 50]))
        ->assertRedirect(route('discover.index', ['search' => ProspectSearch::sole()->ulid]));

    $search = ProspectSearch::sole();
    expect($search->status)->toBe(ProspectSearch::COMPLETED)
        ->and(array_column($search->results, 'place_id'))->toBe(['a', 'b'])
        ->and($search->results_count)->toBe(2)
        ->and($finder->queries[0])->toEqual(new BusinessQuery('hotels', 'Downtown, Austin', 50, 'any', 4.0));

    $this->actingAs($this->owner)->get(route('discover.index'))
        ->assertInertia(fn (Assert $page) => $page->component('discover/Index')
            ->where('selected.status', 'completed')
            ->has('selected.results', 2)
            // What "search again" starts from.
            ->where('selected.criteria.location', 'Downtown, Austin')
            ->where('selected.criteria.max_results', 50)
            ->where('selected.criteria.min_reviews', 10)
            ->where('defaults.location', 'Austin, United States')
            ->where('available', true));
});

test('a longer search is checked on until the provider has the results', function () {
    $finder = finder([
        new FinderResult(FinderResult::RUNNING, 'job-42'),
        new FinderResult(FinderResult::RUNNING),
        FakeBusinessFinder::completed([business('a')], 'job-42'),
    ]);
    $search = ProspectSearch::factory()->create(['workspace_id' => $this->workspace->id, 'status' => ProspectSearch::QUEUED, 'results' => null]);
    $discovery = app(ProspectDiscovery::class);

    expect($discovery->run($search))->toBeTrue()
        ->and($search->fresh()->status)->toBe(ProspectSearch::RUNNING)
        ->and($search->fresh()->provider_job_id)->toBe('job-42')
        ->and($discovery->run($search))->toBeTrue()
        ->and($discovery->run($search))->toBeFalse()
        ->and($finder->polls)->toBe(['job-42', 'job-42'])
        ->and($search->fresh()->status)->toBe(ProspectSearch::COMPLETED)
        ->and($search->fresh()->results_count)->toBe(1);
});

test('a keyword replaces the category', function () {
    $finder = finder([FakeBusinessFinder::completed([business('a')])]);

    $this->actingAs($this->owner)->post(route('discover.store'), searchFor(['category' => null, 'keyword' => 'boutique hotels', 'website' => 'without']));

    expect($finder->queries[0]->keyword)->toBe('boutique hotels')
        ->and($finder->queries[0]->website)->toBe('without');
});

test('searches stop at the plan\'s monthly allowance, and failed searches do not count', function () {
    Plan::factory()->default()->with(['prospect_searches_per_month' => 1])->create();
    app(EntitlementService::class)->forget();
    ProspectSearch::factory()->create(['workspace_id' => $this->workspace->id, 'status' => ProspectSearch::FAILED]);
    ProspectSearch::factory()->create(['workspace_id' => $this->workspace->id, 'created_at' => now()->subMonth()->startOfMonth()]);
    finder([FakeBusinessFinder::completed([business('a')]), FakeBusinessFinder::completed([business('a')])]);

    $this->actingAs($this->owner)->post(route('discover.store'), searchFor())->assertSessionHasNoErrors();
    $this->actingAs($this->owner)->post(route('discover.store'), searchFor());

    expect(ProspectSearch::where('workspace_id', $this->workspace->id)->count())->toBe(3);

    $this->actingAs($this->owner)->get(route('discover.index'))
        ->assertInertia(fn (Assert $page) => $page->where('allowance', ['limit' => 1, 'used' => 1]));
});

test('a provider failure fails the search with a safe message', function () {
    finder([new FinderResult(FinderResult::FAILED, 'job-1', error: 'That location was not recognised.', detail: 'invalid location')]);

    $this->actingAs($this->owner)->post(route('discover.store'), searchFor());

    $search = ProspectSearch::sole();
    expect($search->status)->toBe(ProspectSearch::FAILED)
        ->and($search->error)->toBe('That location was not recognised.');
});

test('a rejected request fails the search without retrying, and server errors are retried', function () {
    $search = ProspectSearch::factory()->create(['workspace_id' => $this->workspace->id, 'status' => ProspectSearch::QUEUED]);
    $rejected = new RequestException(new Response(Http::response(['error' => 'Unauthorized'], 401)->wait()));
    $serverError = new RequestException(new Response(Http::response('Oops', 503)->wait()));
    finder([$serverError, $rejected]);

    expect(fn () => app(ProspectDiscovery::class)->run($search))->toThrow(RequestException::class)
        ->and($search->fresh()->status)->toBe(ProspectSearch::QUEUED);

    app(ProspectDiscovery::class)->run($search);

    expect($search->fresh()->status)->toBe(ProspectSearch::FAILED)
        ->and($search->fresh()->error)->toBe('Business search is unavailable right now. Please try again later.');
});

test('searching needs the provider to be set up and a valid size', function () {
    finder([], configured: false);

    $this->actingAs($this->owner)->post(route('discover.store'), searchFor())->assertSessionHasErrors('location');
    $this->actingAs($this->owner)->post(route('discover.store'), searchFor(['max_results' => 5000]))->assertSessionHasErrors('max_results');

    expect(ProspectSearch::count())->toBe(0);
});

test('chosen results become prospects once, skipping businesses already listed', function () {
    $search = ProspectSearch::factory()->withResults([
        business('a')->toArray(),
        business('b', ['website' => null, 'email' => null])->toArray(),
        business('c')->toArray(),
        business('d')->toArray(),
    ])->create(['workspace_id' => $this->workspace->id, 'category' => 'hotels']);
    Prospect::factory()->create(['workspace_id' => $this->workspace->id, 'name' => 'Hotel c', 'phone' => '+1 512 1 000 c']);

    $this->actingAs($this->owner)->post(route('discover.add', $search), ['place_ids' => ['a', 'b', 'c']])->assertRedirect();
    $this->actingAs($this->owner)->post(route('discover.add', $search), ['place_ids' => ['a']]);

    $added = Prospect::where('source', ProspectSource::Discovery)->orderBy('source_ref')->get();
    expect($added->pluck('source_ref')->all())->toBe(['a', 'b'])
        ->and($added[0]->category)->toBe('hotels')
        ->and($added[0]->email)->toBe('frontdesk@a.test')
        ->and($added[0]->maps_url)->toBe('https://maps.google.com/?cid=a')
        ->and($added[0]->reviews_count)->toBe(120)
        ->and($added[0]->assigned_to)->toBe($this->owner->id)
        ->and($added[0]->retrieved_at)->not->toBeNull()
        ->and($added[1]->website)->toBeNull()
        ->and($search->fresh()->added_count)->toBe(2);

    $this->actingAs($this->owner)->get(route('discover.index', ['search' => $search->ulid]))
        ->assertInertia(fn (Assert $page) => $page->where('selected.existing', ['a', 'b']));
});

test('viewers can look but not search, and other workspaces\' searches are off limits', function () {
    $viewer = User::factory()->create();
    $this->workspace->addMember($viewer, WorkspaceRole::Viewer);
    $viewer->switchWorkspace($this->workspace);
    finder([FakeBusinessFinder::completed([business('a')])]);

    $this->actingAs($viewer)->get(route('discover.index'))->assertOk();
    $this->actingAs($viewer)->post(route('discover.store'), searchFor())->assertForbidden();

    $theirs = ProspectSearch::factory()->withResults([business('a')->toArray()])->create();
    $this->actingAs($this->owner)->post(route('discover.add', $theirs), ['place_ids' => ['a']])->assertNotFound();
});

test('the Mindcase finder starts a places run and maps the rows', function () {
    Http::fake([
        'api.mindcase.test/v1/data/google-maps/places/run*' => Http::response([
            'job_id' => 'job-9',
            'status' => 'completed',
            'data' => [
                [
                    'placeId' => 'place-1',
                    'businessName' => 'Lakeside Hotel',
                    'category' => 'Hotel',
                    'address' => 'Plot 1415 Congress Ave, Austin',
                    'city' => 'Austin',
                    'country' => 'United States',
                    'phone' => '+1 512 1 277 2700',
                    'emails' => '["not-an-email", "info@lakesidehotel.test"]',
                    'website' => 'https://lakesidehotel.test',
                    'placeUrl' => 'https://maps.google.com/?cid=1',
                    'rating' => '4.43',
                    'reviews' => 12000,
                ],
                ['placeId' => 'place-2', 'businessName' => 'Closed Inn', 'permanentlyClosed' => true],
                ['businessName' => 'No id'],
            ],
        ]),
    ]);

    $finder = new MindcaseFinder('test-key', 'https://api.mindcase.test/v1');
    $result = $finder->start(new BusinessQuery('hotels', 'Austin', 50, 'without', 4.5));

    expect($result->status)->toBe(FinderResult::COMPLETED)
        ->and($result->businesses)->toHaveCount(1)
        ->and($result->businesses[0]->toArray())->toMatchArray([
            'place_id' => 'place-1', 'name' => 'Lakeside Hotel', 'city' => 'Austin', 'email' => 'info@lakesidehotel.test',
            'rating' => 4.4, 'reviews_count' => 12000, 'type' => 'Hotel', 'maps_url' => 'https://maps.google.com/?cid=1',
        ]);

    Http::assertSent(fn (HttpRequest $request): bool => $request->hasHeader('Authorization', 'Bearer test-key')
        && str_contains($request->url(), 'wait=true')
        && $request['params'] === ['keywords' => 'hotels', 'location' => 'Austin', 'maxResults' => 50, 'websiteFilter' => 'withoutWebsite', 'minimumRating' => 'fourAndHalf']);
});

test('the Mindcase finder reports running jobs and safe failure messages', function () {
    Http::fake([
        'api.mindcase.test/v1/data/*' => Http::response(['job_id' => 'job-7', 'status' => 'running']),
        'api.mindcase.test/v1/jobs/job-7/results' => Http::sequence()
            ->push(['status' => 'failed', 'error' => 'Please provide a valid location'])
            ->push(['status' => 'rejected_balance']),
    ]);

    $finder = new MindcaseFinder('test-key', 'https://api.mindcase.test/v1');

    $running = $finder->start(new BusinessQuery('hotels', 'Nowhere'));
    $badLocation = $finder->poll('job-7');
    $noBalance = $finder->poll('job-7');

    expect($running->status)->toBe(FinderResult::RUNNING)
        ->and($running->jobId)->toBe('job-7')
        ->and($badLocation->status)->toBe(FinderResult::FAILED)
        ->and($badLocation->error)->toContain('location was not recognised')
        ->and($noBalance->error)->toBe('Business search is unavailable right now. Please try again later.')
        ->and($noBalance->detail)->toContain('rejected_balance');
});

test('several kinds of business are searched one after another and merged', function () {
    $finder = finder([
        FakeBusinessFinder::completed([business('a'), business('b')]),
        FakeBusinessFinder::completed([business('b'), business('c')]),
    ]);

    $this->actingAs($this->owner)->post(route('discover.store'), searchFor(['terms' => [
        ['keyword' => 'hotels', 'category' => 'hotels'],
        ['keyword' => 'wedding venues', 'category' => 'restaurants'],
    ]]))->assertSessionHasNoErrors();

    $search = ProspectSearch::sole();
    // The queued job comes back for the next kind.
    app(ProspectDiscovery::class)->run($search);
    $search->refresh();

    // "How many" is shared, and one search is charged.
    expect(array_column($finder->queries, 'keyword'))->toBe(['hotels', 'wedding venues'])
        ->and(array_column($finder->queries, 'maxResults'))->toBe([10, 10])
        ->and($search->status)->toBe(ProspectSearch::COMPLETED)
        ->and(array_column($search->results, 'place_id'))->toBe(['a', 'b', 'c'])
        ->and(app(ProspectDiscovery::class)->keyword($search))->toBe('hotels, wedding venues');

    $this->post(route('discover.add', $search), ['place_ids' => ['a', 'c']]);

    expect(Prospect::orderBy('source_ref')->pluck('category')->all())->toBe(['hotels', 'restaurants']);
});

test('a search that breaks part way keeps what it already found', function () {
    finder([
        FakeBusinessFinder::completed([business('a')]),
        new FinderResult(FinderResult::FAILED, error: 'No luck'),
    ]);

    $this->actingAs($this->owner)->post(route('discover.store'), searchFor(['terms' => [
        ['keyword' => 'hotels', 'category' => 'hotels'],
        ['keyword' => 'gyms', 'category' => 'other'],
    ]]));
    app(ProspectDiscovery::class)->run(ProspectSearch::sole());

    expect(ProspectSearch::sole()->status)->toBe(ProspectSearch::COMPLETED)
        ->and(ProspectSearch::sole()->results)->toHaveCount(1);
});

test('machine-made and placeholder addresses are not treated as contacts', function (string $email, bool $real) {
    expect(ContactEmail::isReal($email))->toBe($real);
})->with([
    ['info@lakesidehotel.com', true],
    ['18d2f96d279149989b95faf0a4b41882@sentry-next.wixpress.com', false],
    ['88170cb0c9d64f94b5821ca7fd2d55a4@o42.ingest.sentry.io', false],
    ['you@example.com', false],
    ['logo@2x.png', false],
]);

test('a finished search can be removed from the recent list, but a running one cannot', function () {
    $done = ProspectSearch::factory()->create(['workspace_id' => $this->workspace->id, 'status' => ProspectSearch::COMPLETED]);
    $running = ProspectSearch::factory()->create(['workspace_id' => $this->workspace->id, 'status' => ProspectSearch::QUEUED, 'results' => null]);

    $this->actingAs($this->owner)->delete(route('discover.destroy', $done))->assertRedirect(route('discover.index'));
    $this->actingAs($this->owner)->delete(route('discover.destroy', $running));

    expect(ProspectSearch::find($done->id))->toBeNull()
        ->and(ProspectSearch::find($running->id))->not->toBeNull();
});

test('clearing recent searches keeps running ones and other workspaces', function () {
    ProspectSearch::factory()->count(2)->create(['workspace_id' => $this->workspace->id, 'status' => ProspectSearch::COMPLETED]);
    $running = ProspectSearch::factory()->create(['workspace_id' => $this->workspace->id, 'status' => ProspectSearch::QUEUED, 'results' => null]);
    $other = ProspectSearch::factory()->create(['status' => ProspectSearch::COMPLETED]);

    $this->actingAs($this->owner)->delete(route('discover.clear'))->assertRedirect(route('discover.index'));

    expect(ProspectSearch::pluck('id')->all())->toEqualCanonicalizing([$running->id, $other->id]);
});

test('another workspace\'s search cannot be removed', function () {
    $other = ProspectSearch::factory()->create(['status' => ProspectSearch::COMPLETED]);

    $this->actingAs($this->owner)->delete(route('discover.destroy', $other))->assertNotFound();
});

test('a distance search keeps only businesses inside the radius, nearest first', function () {
    Http::fake(['nominatim.openstreetmap.org/*' => Http::response([['lat' => '30.2672', 'lon' => '-97.7431']])]);
    finder([FakeBusinessFinder::completed([
        business('far', ['latitude' => 30.5083, 'longitude' => -97.6789]),
        business('near', ['latitude' => 30.2750, 'longitude' => -97.7400]),
        business('here', ['latitude' => 30.2672, 'longitude' => -97.7431]),
        business('unplaced'),
    ])]);

    $this->actingAs($this->owner)->post(route('discover.store'), searchFor(['location' => 'Austin, United States', 'radius_miles' => 5, 'near' => '78701']))
        ->assertSessionHasNoErrors();

    $search = ProspectSearch::sole();
    expect(array_column($search->results, 'place_id'))->toBe(['here', 'near'])
        ->and($search->results[1]['distance_miles'])->toBeGreaterThan(0.0)
        ->and($search->filters['radius_miles'])->toBe(5);
    Http::assertSent(fn (HttpRequest $request) => str_contains(urldecode($request->url()), '78701, Austin'));
});

test('a centre that is not on the map stops the search before it is paid for', function () {
    Http::fake(['nominatim.openstreetmap.org/*' => Http::response([])]);
    $finder = finder([]);

    $this->actingAs($this->owner)->post(route('discover.store'), searchFor(['radius_miles' => 5, 'near' => 'nowhere at all']))
        ->assertSessionHasErrors('near');

    expect(ProspectSearch::count())->toBe(0)
        ->and($finder->queries)->toBe([]);
});
