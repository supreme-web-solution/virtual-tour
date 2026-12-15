<?php

use App\Enums\WorkspaceMode;
use App\Enums\WorkspaceRole;
use App\Models\User;
use App\Models\Workspace;
use Inertia\Testing\AssertableInertia as Assert;

function agencyDetails(array $overrides = []): array
{
    return [
        'name' => 'Elite Virtual Tours',
        'tagline' => 'Immersive tours for hotels',
        'primary_color' => '#2563EB',
        'secondary_color' => '#0F172A',
        'accent_color' => '#10B981',
        'markets' => ['hotels', 'real_estate'],
        'country' => 'United States',
        'city' => 'Austin',
        'service_areas' => 'Downtown, South Congress',
        'currency' => 'GBP',
        'email' => 'hello@elite.test',
        'phone' => '+1 512 555 0100',
        'whatsapp' => '',
        'website' => '',
        ...$overrides,
    ];
}

test('a new owner is sent to the agency setup wizard before anything else', function () {
    $user = User::factory()->needsOnboarding()->create();

    $this->actingAs($user)->get(route('dashboard'))->assertRedirect(route('onboarding.show'));
    $this->actingAs($user)->get(route('tours.index'))->assertRedirect(route('onboarding.show'));

    $this->actingAs($user)->get(route('onboarding.show'))
        ->assertInertia(fn (Assert $page) => $page->component('onboarding/Index')->where('firstRun', true)->has('markets', 7));
});

test('launching the agency saves its profile, publishes its page and opens the app', function () {
    $user = User::factory()->needsOnboarding()->create();

    $this->actingAs($user)->post(route('onboarding.store'), agencyDetails())->assertRedirect(route('dashboard'));

    $workspace = $user->fresh()->currentWorkspace;

    expect($workspace->name)->toBe('Elite Virtual Tours')
        ->and($workspace->mode)->toBe(WorkspaceMode::Agency)
        ->and($workspace->needsOnboarding())->toBeFalse()
        ->and($workspace->brand()['primary_color'])->toBe('#2563EB')
        ->and($workspace->agencyProfile())->toMatchArray([
            'markets' => ['hotels', 'real_estate'],
            'country' => 'United States',
            'currency' => 'GBP',
            'secondary_color' => '#0F172A',
            'whatsapp' => null,
        ])
        ->and($workspace->channel_enabled)->toBeTrue()
        ->and($workspace->channel_slug)->toBe('elite-virtual-tours');

    $this->actingAs($user->fresh())->get(route('dashboard'))->assertOk();
});

test('agency page addresses stay unique', function () {
    Workspace::factory()->create(['channel_slug' => 'elite-virtual-tours']);
    $user = User::factory()->needsOnboarding()->create();

    $this->actingAs($user)->post(route('onboarding.store'), agencyDetails());

    expect($user->fresh()->currentWorkspace->channel_slug)->toBe('elite-virtual-tours-2');
});

test('choosing to just create tours skips the agency setup', function () {
    $user = User::factory()->needsOnboarding()->create();

    $this->actingAs($user)->post(route('onboarding.creator'))->assertRedirect(route('dashboard'));

    $workspace = $user->fresh()->currentWorkspace;
    expect($workspace->mode)->toBe(WorkspaceMode::Creator)
        ->and($workspace->needsOnboarding())->toBeFalse()
        ->and($workspace->channel_enabled)->toBeFalse();

    $this->actingAs($user->fresh())->get(route('dashboard'))->assertOk();
});

test('the wizard needs a name, at least one market, a country and a supported currency', function () {
    $user = User::factory()->needsOnboarding()->create();

    $this->actingAs($user)
        ->post(route('onboarding.store'), agencyDetails(['name' => '', 'markets' => [], 'country' => '', 'currency' => 'XYZ', 'primary_color' => 'blue']))
        ->assertSessionHasErrors(['name', 'markets', 'country', 'currency', 'primary_color']);

    $this->actingAs($user)
        ->post(route('onboarding.store'), agencyDetails(['markets' => ['spaceships']]))
        ->assertSessionHasErrors('markets.0');

    expect($user->fresh()->currentWorkspace->needsOnboarding())->toBeTrue();
});

test('only owners are sent to the wizard, and only owners and admins can edit agency details', function () {
    $owner = User::factory()->needsOnboarding()->create();
    $workspace = $owner->currentWorkspace;
    $editor = User::factory()->create();
    $workspace->addMember($editor, WorkspaceRole::Editor);
    $editor->switchWorkspace($workspace);

    $this->actingAs($editor)->get(route('dashboard'))->assertOk();
    $this->actingAs($editor)->get(route('onboarding.show'))->assertForbidden();
    $this->actingAs($editor)->post(route('onboarding.store'), agencyDetails())->assertForbidden();
});

test('a launched agency can come back and update its details without re-publishing', function () {
    $user = User::factory()->withWorkspace()->create();
    $workspace = $user->currentWorkspace;

    $this->actingAs($user)->get(route('onboarding.show'))
        ->assertInertia(fn (Assert $page) => $page->where('firstRun', false));

    $this->actingAs($user)->post(route('onboarding.store'), agencyDetails(['name' => 'Renamed Agency']));

    expect($workspace->fresh()->name)->toBe('Renamed Agency')
        ->and($workspace->fresh()->channel_enabled)->toBeFalse();
});

test('a newly created extra workspace goes through the wizard too', function () {
    $user = User::factory()->withWorkspace()->create();

    $this->actingAs($user)->post(route('workspaces.store'), ['name' => 'Second Agency']);

    $this->actingAs($user->fresh())->get(route('dashboard'))->assertRedirect(route('onboarding.show'));
});
