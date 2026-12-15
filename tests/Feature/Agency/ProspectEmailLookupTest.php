<?php

use App\Enums\WorkspaceRole;
use App\Jobs\Agency\LookupProspectEmail;
use App\Models\Prospect;
use App\Models\User;
use App\Services\Agency\Discovery\WebsiteEmailLookup;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;

beforeEach(function () {
    config(['services.mindcase.key' => 'test-key', 'services.mindcase.base_url' => 'https://mindcase.test/v1']);

    $this->owner = User::factory()->withWorkspace()->create();
    $this->workspace = $this->owner->currentWorkspace;
    $this->prospect = Prospect::factory()->create([
        'workspace_id' => $this->workspace->id,
        'email' => null,
        'website' => 'https://seasidehotel.example',
        'maps_url' => null,
    ]);
});

test('asking for an email queues a lookup and marks the prospect as looking', function () {
    Queue::fake();

    $this->actingAs($this->owner)
        ->post(route('prospects.email-lookup', $this->prospect))
        ->assertRedirect();

    Queue::assertPushed(LookupProspectEmail::class);
    expect($this->prospect->fresh()->email_lookup_status)->toBe('queued');
});

test('the website typed on the page is used even before it is saved', function () {
    Queue::fake();
    $this->prospect->forceFill(['website' => null])->save();

    $this->actingAs($this->owner)
        ->post(route('prospects.email-lookup', $this->prospect), ['website' => 'https://typed.example'])
        ->assertRedirect();

    expect($this->prospect->fresh()->website)->toBe('https://typed.example');
});

test('a lookup needs a website or a Maps link', function () {
    Queue::fake();
    $this->prospect->forceFill(['website' => null])->save();

    $this->actingAs($this->owner)->post(route('prospects.email-lookup', $this->prospect))->assertRedirect();

    Queue::assertNothingPushed();
    expect($this->prospect->fresh()->email_lookup_status)->toBe('idle');
});

test('no lookup is queued when the prospect already has an email', function () {
    Queue::fake();
    $this->prospect->forceFill(['email' => 'hello@seasidehotel.example'])->save();

    $this->actingAs($this->owner)->post(route('prospects.email-lookup', $this->prospect))->assertRedirect();

    Queue::assertNothingPushed();
});

test('the lookup saves an email published on the website', function () {
    Http::fake(['mindcase.test/*' => Http::response(['status' => 'completed', 'data' => [['email' => 'reservations@seasidehotel.example']]])]);

    $this->prospect->forceFill(['email_lookup_status' => 'queued'])->save();
    (new LookupProspectEmail($this->prospect))->handle(app(WebsiteEmailLookup::class));

    $fresh = $this->prospect->fresh();
    expect($fresh->email)->toBe('reservations@seasidehotel.example')
        ->and($fresh->email_lookup_status)->toBe('idle')
        ->and($fresh->email_lookup_empty)->toBeFalse();
});

test('the Maps listing is tried before the website', function () {
    Http::fake([
        'mindcase.test/v1/data/google-maps/places/run*' => Http::response(['status' => 'completed', 'data' => [['emails' => ['maps@seasidehotel.example']]]]),
        'mindcase.test/v1/data/leads/contacts/run*' => Http::response(['status' => 'completed', 'data' => [['email' => 'site@seasidehotel.example']]]),
    ]);

    $this->prospect->forceFill(['email_lookup_status' => 'queued', 'maps_url' => 'https://www.google.com/maps/place/?q=place_id:abc'])->save();
    (new LookupProspectEmail($this->prospect))->handle(app(WebsiteEmailLookup::class));

    expect($this->prospect->fresh()->email)->toBe('maps@seasidehotel.example');
});

test('when nothing is found the prospect is marked as empty, not failed', function () {
    Http::fake(['mindcase.test/*' => Http::response(['status' => 'completed', 'data' => []])]);

    $this->prospect->forceFill(['email_lookup_status' => 'queued'])->save();
    (new LookupProspectEmail($this->prospect))->handle(app(WebsiteEmailLookup::class));

    $fresh = $this->prospect->fresh();
    expect($fresh->email)->toBeNull()
        ->and($fresh->email_lookup_empty)->toBeTrue()
        ->and($fresh->email_lookup_status)->toBe('idle');
});

test('a provider failure marks the lookup as failed', function () {
    Http::fake(['mindcase.test/*' => Http::response([], 500)]);

    $this->prospect->forceFill(['email_lookup_status' => 'queued'])->save();
    (new LookupProspectEmail($this->prospect))->handle(app(WebsiteEmailLookup::class));

    expect($this->prospect->fresh()->email_lookup_status)->toBe('failed');
});

test('placeholder and tracking addresses are not saved', function () {
    Http::fake(['mindcase.test/*' => Http::response(['status' => 'completed', 'data' => [['email' => 'abc123def456abc123def456@sentry.io']]])]);

    $this->prospect->forceFill(['email_lookup_status' => 'queued'])->save();
    (new LookupProspectEmail($this->prospect))->handle(app(WebsiteEmailLookup::class));

    expect($this->prospect->fresh()->email)->toBeNull();
});

test('a prospect from another workspace cannot be looked up, and viewers cannot ask', function () {
    $other = Prospect::factory()->create(['email' => null, 'website' => 'https://other.example']);
    $this->actingAs($this->owner)->post(route('prospects.email-lookup', $other))->assertNotFound();

    $viewer = User::factory()->create();
    $this->workspace->addMember($viewer, WorkspaceRole::Viewer);
    $viewer->switchWorkspace($this->workspace);

    $this->actingAs($viewer)->post(route('prospects.email-lookup', $this->prospect))->assertForbidden();
});
