<?php

use App\Enums\ActivityType;
use App\Enums\ProjectStatus;
use App\Enums\WorkspaceRole;
use App\Mail\ClientMail;
use App\Models\Client;
use App\Models\CrmActivity;
use App\Models\Project;
use App\Models\Property;
use App\Models\Proposal;
use App\Models\Prospect;
use App\Models\TourScene;
use App\Models\User;
use App\Models\VirtualTour;
use App\Notifications\ClientActivityNotification;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->owner = User::factory()->withWorkspace()->create();
    $this->workspace = $this->owner->currentWorkspace;
    $this->client = Client::factory()->create(['workspace_id' => $this->workspace->id, 'name' => 'Grand Hotel', 'contact_name' => 'Ada', 'email' => 'ada@grand.test']);
    $this->property = Property::factory()->create(['workspace_id' => $this->workspace->id, 'client_id' => $this->client->id]);
});

function tourFor(Property $property, bool $published = false): VirtualTour
{
    $factory = VirtualTour::factory()->inWorkspace($property->workspace);
    $tour = ($published ? $factory->published() : $factory)->create(['property_id' => $property->id]);
    TourScene::factory()->forTour($tour)->create();

    return $tour;
}

function projectIn(ProjectStatus $status, array $attributes = []): Project
{
    $project = Project::factory()->create(['client_id' => test()->client->id, 'property_id' => test()->property->id, 'assignee_id' => test()->owner->id, ...$attributes]);
    $project->forceFill(['status' => $status])->save();

    return $project;
}

test('accepting a proposal starts a project awaiting payment, once', function () {
    Notification::fake();
    $prospect = Prospect::factory()->create(['workspace_id' => $this->workspace->id, 'name' => 'Lagoon Suites']);
    $proposal = Proposal::factory()->forProspect($prospect)->sent()->create(['user_id' => $this->owner->id]);

    $this->post(route('proposals.public.accept', $proposal->token), ['name' => 'Ada', 'agree' => '1'])->assertSessionHasNoErrors();

    $project = Project::sole();
    expect($project->status)->toBe(ProjectStatus::AwaitingPayment)
        ->and($project->title)->toBe('Virtual tour for Lagoon Suites')
        ->and($project->proposal_id)->toBe($proposal->id)
        ->and($project->client->name)->toBe('Lagoon Suites')
        ->and($project->assignee_id)->toBe($this->owner->id)
        ->and(array_column($project->deliverables, 'label'))->toBe($proposal->sections()['deliverables']);
});

test('the agency manages a project and only links its client\'s properties', function () {
    $this->actingAs($this->owner)->post(route('projects.store'), ['client' => $this->client->ulid, 'title' => 'New wing'])
        ->assertRedirect(route('projects.show', Project::sole()));
    $project = Project::sole();
    $theirs = Property::factory()->create(['workspace_id' => $this->workspace->id, 'client_id' => Client::factory()->create(['workspace_id' => $this->workspace->id])->id]);
    $unlinked = Property::factory()->create(['workspace_id' => $this->workspace->id]);

    $this->actingAs($this->owner)->put(route('projects.update', $project), ['title' => 'New wing', 'property' => $theirs->ulid])->assertSessionHasErrors('property');
    $this->actingAs($this->owner)->put(route('projects.update', $project), [
        'title' => 'New wing tour',
        'property' => $unlinked->ulid,
        'assignee_id' => (string) $this->owner->id,
        'deliverables' => [['label' => 'Hosted tour', 'url' => 'https://files.test/a.zip', 'done' => true]],
    ])->assertSessionHasNoErrors();

    expect($project->fresh()->property_id)->toBe($unlinked->id)
        ->and($unlinked->fresh()->client_id)->toBe($this->client->id)
        ->and($project->fresh()->deliverables[0]['done'])->toBeTrue();

    $this->actingAs($this->owner)->patch(route('projects.status', $project), ['status' => 'delivered'])->assertSessionHasNoErrors();
    expect($project->fresh()->delivered_at)->not->toBeNull();

    $this->actingAs($this->owner)->get(route('projects.show', $project))
        ->assertInertia(fn (Assert $page) => $page->component('projects/Show')->where('client.name', 'Grand Hotel'));
    $this->actingAs($this->owner)->get(route('projects.index', ['status' => 'delivered']))
        ->assertInertia(fn (Assert $page) => $page->has('projects', 1)->where('counts.delivered', 1));
});

test('requesting approval needs a tour, then emails the client their portal', function () {
    Mail::fake();
    $project = projectIn(ProjectStatus::InProduction, ['approved_at' => now(), 'approved_by' => 'Old']);

    $this->actingAs($this->owner)->post(route('projects.review', $project), ['via' => 'email'])->assertSessionHasErrors('via');

    tourFor($this->property);
    $this->actingAs($this->owner)->post(route('projects.review', $project), ['via' => 'email'])->assertSessionHasNoErrors();

    $url = $this->client->fresh()->portalUrl();
    expect($project->fresh()->status)->toBe(ProjectStatus::ClientReview)
        ->and($project->fresh()->approved_at)->toBeNull()
        ->and($url)->not->toBeNull();
    Mail::assertSent(ClientMail::class, fn (ClientMail $mail): bool => $mail->hasTo('ada@grand.test') && $mail->buttonUrl === $url);
});

test('the client sees their own projects, previews shared work and opens live tours', function () {
    $draft = tourFor($this->property);
    $project = projectIn(ProjectStatus::InProduction, ['deliverables' => [['label' => 'Files', 'url' => 'https://files.test/a.zip', 'done' => false]], 'notes' => 'Secret margin']);
    $this->client->ensurePortal();
    $other = Client::factory()->create(['workspace_id' => $this->workspace->id]);
    Project::factory()->create(['client_id' => $other->id]);
    $token = $this->client->portal_token;

    $this->get(route('portal.show', $token))
        ->assertInertia(fn (Assert $page) => $page->component('public/Portal')
            ->has('projects', 1)
            ->where('projects.0.tours', [])
            ->where('projects.0.deliverables.0.url', null)
            ->missing('projects.0.notes'));
    $this->get(route('portal.tour', [$token, $draft]))->assertNotFound();

    $project->refresh()->forceFill(['status' => ProjectStatus::ClientReview])->save();
    $this->get(route('portal.show', $token))
        ->assertInertia(fn (Assert $page) => $page->where('projects.0.tours.0.live', false)->where('projects.0.can_review', true));
    $this->get(route('portal.tour', [$token, $draft]))
        ->assertInertia(fn (Assert $page) => $page->component('public/TourViewer')->where('preview', true)->where('tour.lead', null));

    $live = tourFor($this->property, published: true);
    $project->forceFill(['status' => ProjectStatus::Published])->save();
    $this->get(route('portal.show', $token))
        ->assertInertia(fn (Assert $page) => $page->has('tours', 1)
            ->where('tours.0.id', $live->ulid)
            ->where('projects.0.deliverables.0.url', 'https://files.test/a.zip'));

    expect($this->client->fresh()->portal_viewed_at)->not->toBeNull();
});

test('a portal never reaches another client\'s work', function () {
    $this->client->ensurePortal();
    $token = $this->client->portal_token;
    $otherClient = Client::factory()->create(['workspace_id' => $this->workspace->id]);
    $otherProperty = Property::factory()->create(['workspace_id' => $this->workspace->id, 'client_id' => $otherClient->id]);
    $theirTour = tourFor($otherProperty, published: true);
    $theirProject = Project::factory()->create(['client_id' => $otherClient->id]);
    $theirProject->forceFill(['status' => ProjectStatus::ClientReview])->save();

    $this->get(route('portal.tour', [$token, $theirTour]))->assertNotFound();
    $this->post(route('portal.approve', [$token, $theirProject->ulid]), ['name' => 'Ada'])->assertNotFound();
    $this->post(route('portal.messages', [$token, $theirProject->ulid]), ['body' => 'Hi'])->assertNotFound();
    $this->get(route('portal.show', str_repeat('a', 40)))->assertNotFound();
});

test('the client approves or asks for changes, and the agency hears about it', function () {
    Notification::fake();
    tourFor($this->property);
    $this->client->ensurePortal();
    $token = $this->client->portal_token;
    $project = projectIn(ProjectStatus::ClientReview);

    $this->post(route('portal.changes', [$token, $project->ulid]), ['body' => 'Brighten the lobby'])->assertSessionHasNoErrors();
    expect($project->fresh()->status)->toBe(ProjectStatus::Revisions)
        ->and($project->messages()->sole()->kind)->toBe('revision');
    $this->post(route('portal.approve', [$token, $project->ulid]), ['name' => 'Ada'])->assertSessionHasErrors('name');

    $project->refresh()->forceFill(['status' => ProjectStatus::ClientReview])->save();
    $this->post(route('portal.approve', [$token, $project->ulid]), ['name' => 'Ada Obi'])->assertSessionHasNoErrors();

    expect($project->fresh()->approved_by)->toBe('Ada Obi')
        ->and(CrmActivity::where('type', ActivityType::ClientApproved)->count())->toBe(1)
        ->and(CrmActivity::where('type', ActivityType::RevisionRequested)->count())->toBe(1);
    Notification::assertSentToTimes($this->owner, ClientActivityNotification::class, 2);
});

test('messages go both ways and new requests land on the client\'s timeline', function () {
    Notification::fake();
    $this->client->ensurePortal();
    $token = $this->client->portal_token;
    $project = projectIn(ProjectStatus::InProduction);

    $this->actingAs($this->owner)->post(route('projects.messages', $project), ['body' => 'Shoot is on Friday'])->assertSessionHasNoErrors();
    auth()->logout();
    $this->post(route('portal.messages', [$token, $project->ulid]), ['body' => 'Great'])->assertSessionHasNoErrors();
    $this->post(route('portal.requests', $token), ['name' => 'Ada', 'details' => 'Tour our event hall'])
        ->assertInertiaFlash('requestSent', true);

    expect($project->messages()->orderBy('id')->pluck('from_client')->all())->toBe([false, true])
        ->and(CrmActivity::where('type', ActivityType::ProjectRequest)->sole()->client_id)->toBe($this->client->id);
    Notification::assertSentTimes(ClientActivityNotification::class, 2);
});

test('the portal can be switched on, replaced and switched off, but not by viewers', function () {
    Mail::fake();
    $this->actingAs($this->owner)->post(route('clients.portal', $this->client), ['action' => 'email'])->assertSessionHasNoErrors();
    $first = $this->client->fresh()->portal_token;
    Mail::assertSent(ClientMail::class);

    $this->actingAs($this->owner)->post(route('clients.portal', $this->client), ['action' => 'reset']);
    expect($this->client->fresh()->portal_token)->not->toBe($first);
    auth()->logout();
    $this->get(route('portal.show', $first))->assertNotFound();

    $this->actingAs($this->owner)->post(route('clients.portal', $this->client), ['action' => 'disable']);
    expect($this->client->fresh()->portal_token)->toBeNull();

    $viewer = User::factory()->create();
    $this->workspace->addMember($viewer, WorkspaceRole::Viewer);
    $viewer->switchWorkspace($this->workspace);
    $this->actingAs($viewer)->post(route('clients.portal', $this->client), ['action' => 'enable'])->assertForbidden();
    $this->actingAs($this->owner)->get(route('projects.show', Project::factory()->create()))->assertNotFound();
});
