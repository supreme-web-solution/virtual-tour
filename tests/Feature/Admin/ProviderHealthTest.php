<?php

use App\Models\ProviderCheck;
use App\Models\ProviderEvent;
use App\Models\User;
use App\Services\Agency\Discovery\PeopleFinder;
use App\Services\Platform\ProviderHealth;
use Illuminate\Support\Facades\Http;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    config([
        'services.openai.api_key' => null,
        'services.cloudinary.cloud_name' => null,
        'services.cloudinary.api_key' => null,
        'services.cloudinary.api_secret' => null,
        'services.skybox.api_key' => null,
        'services.fal.key' => null,
        'services.mindcase.key' => 'test-key',
        'services.mindcase.base_url' => 'https://api.mindcase.test/v1',
        'ai_calling.retell.api_key' => null,
        'ai_calling.zernio.api_key' => null,
        'services.cloudflare.api_token' => null,
    ]);
    $this->admin = makeAdmin(User::factory()->withWorkspace()->create());
    $this->actingAs($this->admin);
});

function providerRow(string $key): array
{
    return collect(app(ProviderHealth::class)->overview())->firstWhere('key', $key);
}

function fakeMindcase(float $remaining, int $keyStatus = 404): void
{
    Http::fake([
        'api.mindcase.test/v1/balance' => Http::response(['usd_remaining' => $remaining]),
        'api.mindcase.test/v1/jobs/*' => Http::response([], $keyStatus),
    ]);
}

test('only an administrator can open the page', function () {
    $this->get(route('admin.provider-health.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('admin/ProviderHealth')->has('providers', 10));

    $this->actingAs(User::factory()->withWorkspace()->create());
    $this->get(route('admin.provider-health.index'))->assertForbidden();
    $this->post(route('admin.provider-health.check'))->assertForbidden();
});

test('a provider with no key shows as not set up, without calling it', function () {
    Http::fake();

    $this->post(route('admin.provider-health.check', 'openai'))->assertRedirect();

    expect(providerRow('openai')['state'])->toBe('missing');
    Http::assertNothingSent();
});

test('a working key with plenty of balance is healthy and shows what is left', function () {
    fakeMindcase(25.5);

    $this->post(route('admin.provider-health.check', 'mindcase'));

    expect(providerRow('mindcase'))->toMatchArray(['state' => 'ok', 'balance' => '$25.50 left']);
});

test('a low balance is flagged before it runs out', function () {
    fakeMindcase(1.6);

    $this->post(route('admin.provider-health.check', 'mindcase'));

    expect(providerRow('mindcase'))->toMatchArray(['state' => 'low', 'balance' => '$1.60 left']);
});

test('a refused key needs attention', function () {
    fakeMindcase(0, keyStatus: 401);

    $this->post(route('admin.provider-health.check', 'mindcase'));

    expect(providerRow('mindcase')['state'])->toBe('problem')
        ->and(providerRow('mindcase')['message'])->toContain('rejected');
});

test('cloudinary shows how much of its monthly credits are used', function (int $used, string $state) {
    config(['services.cloudinary.cloud_name' => 'demo', 'services.cloudinary.api_key' => 'k', 'services.cloudinary.api_secret' => 's']);
    Http::fake([
        'api.cloudinary.com/v1_1/demo/ping' => Http::response(['status' => 'ok']),
        'api.cloudinary.com/v1_1/demo/usage' => Http::response(['credits' => ['usage' => $used, 'limit' => 25, 'used_percent' => $used / 25 * 100]]),
    ]);

    $this->post(route('admin.provider-health.check', 'cloudinary'));

    expect(providerRow('cloudinary'))->toMatchArray(['state' => $state, 'balance' => "{$used} of 25 monthly credits used"]);
})->with([[10, 'ok'], [21, 'low'], [27, 'problem']]);

test('repeated credit failures are counted once, not listed again', function () {
    config(['services.openai.api_key' => 'sk-test']);
    $health = app(ProviderHealth::class);

    $health->report('openai', 429, 'You exceeded your current quota, please check your plan and billing details.', 'Photo enhancing');
    $health->report('openai', 429, 'You exceeded your current quota again.', 'Photo enhancing');

    expect(ProviderEvent::count())->toBe(1)
        ->and(ProviderEvent::first())->toMatchArray(['kind' => 'credit', 'occurrences' => 2])
        ->and(providerRow('openai'))->toMatchArray(['state' => 'problem', 'openProblems' => 1]);
});

test('an out of credit failure shows as a problem until it is marked topped up', function () {
    config(['services.openai.api_key' => 'sk-test']);
    ProviderCheck::factory()->create(['provider' => 'openai', 'state' => 'ok']);
    app(ProviderHealth::class)->report('openai', 402, 'insufficient credit', 'Descriptions');

    expect(providerRow('openai')['state'])->toBe('problem')->and(providerRow('openai')['message'])->toContain('Ran out of credit');

    $this->post(route('admin.provider-health.resolve', 'openai'))->assertRedirect();

    expect(providerRow('openai')['state'])->toBe('ok')->and(ProviderEvent::first()->resolved_at)->not->toBeNull();
});

test('a healthy balance clears an earlier out of credit failure', function () {
    app(ProviderHealth::class)->report('mindcase', 402, 'rejected_balance', 'Find businesses');
    fakeMindcase(30);

    $this->post(route('admin.provider-health.check', 'mindcase'));

    expect(providerRow('mindcase')['state'])->toBe('ok')->and(ProviderEvent::open()->count())->toBe(0);
});

test('only credit, key and limit failures are recorded', function () {
    $health = app(ProviderHealth::class);

    $health->report('openai', 500, 'Server error');
    $health->report('openai', 400, 'Bad request');
    $health->report('not-a-provider', 402, 'insufficient credit');
    $health->report('fal', 401, 'Unauthorized');
    $health->report('skybox', 429, 'Busy');

    expect(ProviderEvent::orderBy('id')->pluck('kind', 'provider')->all())->toBe(['fal' => 'key', 'skybox' => 'limit']);
});

test('a search that is rejected for balance is logged against Mindcase', function () {
    Http::fake(['api.mindcase.test/v1/data/*' => Http::response(['status' => 'rejected_balance'])]);

    (new PeopleFinder('test-key', 'https://api.mindcase.test/v1'))->start(['https://a.test'], 3);

    expect(ProviderEvent::sole())->toMatchArray(['provider' => 'mindcase', 'kind' => 'credit', 'source' => 'Decision makers']);
});

test('the scheduled check tests every provider', function () {
    fakeMindcase(10);

    $this->artisan('providers:check')->assertSuccessful();

    expect(ProviderCheck::count())->toBe(10)
        ->and(ProviderCheck::where('provider', 'mindcase')->value('state'))->toBe('ok');
});

test('an unknown provider is not found', function () {
    $this->post(route('admin.provider-health.check', 'nope'))->assertNotFound();
    $this->post(route('admin.provider-health.resolve', 'nope'))->assertNotFound();
});
