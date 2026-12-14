<?php

use App\Enums\WorkspaceRole;
use App\Jobs\Media\DeleteStoredMedia;
use App\Models\MediaAsset;
use App\Models\Plan;
use App\Models\Subscription;
use App\Models\User;
use App\Models\VirtualTour;
use App\Models\Workspace;
use App\Services\Credits\CreditService;
use Illuminate\Support\Facades\Queue;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    config(['ai.credits.starter_balance' => 50]);
    $this->owner = User::factory()->withWorkspace()->create();
    $this->personal = $this->owner->currentWorkspace;
});

test('a user creates extra workspaces, owns them and lands in the new one', function () {
    $this->actingAs($this->owner)
        ->post(route('workspaces.store'), ['name' => '  Elite Virtual Tours '])
        ->assertRedirect(route('dashboard'));

    $agency = Workspace::where('name', 'Elite Virtual Tours')->sole();

    expect($agency->is_personal)->toBeFalse()
        ->and($agency->owner_id)->toBe($this->owner->id)
        ->and($this->owner->fresh()->current_workspace_id)->toBe($agency->id)
        ->and($this->owner->fresh()->roleIn($agency))->toBe(WorkspaceRole::Owner)
        ->and(app(CreditService::class)->available($agency->id))->toBe(0)
        ->and(app(CreditService::class)->available($this->personal->id))->toBe(50);

    $this->actingAs($this->owner->fresh())->get(route('onboarding.show'))
        ->assertInertia(fn (Assert $page) => $page->has('workspaces', 2)->where('workspace.name', 'Elite Virtual Tours')->where('firstRun', true));
});

test('each workspace lists only its own tours, and outsiders cannot open them', function () {
    $tour = VirtualTour::factory()->create(['workspace_id' => $this->personal->id, 'title' => 'Personal tour']);
    $this->actingAs($this->owner)->post(route('workspaces.store'), ['name' => 'Agency']);
    Workspace::where('name', 'Agency')->update(['onboarded_at' => now()]);

    $this->actingAs($this->owner->fresh())->get(route('tours.index'))
        ->assertInertia(fn (Assert $page) => $page->where('tours.data', []));

    $this->actingAs($this->owner)->post(route('workspaces.switch', $this->personal));
    $this->actingAs($this->owner)->get(route('tours.index'))
        ->assertInertia(fn (Assert $page) => $page->where('tours.data.0.title', 'Personal tour'));

    $outsider = User::factory()->withWorkspace()->create();
    $this->actingAs($outsider)->get(route('tours.edit', $tour))->assertForbidden();
});

test('the number of owned workspaces is capped and names are required', function () {
    config(['workspaces.max_owned' => 2]);

    $this->actingAs($this->owner)->post(route('workspaces.store'), ['name' => ''])->assertSessionHasErrors('name');
    $this->actingAs($this->owner)->post(route('workspaces.store'), ['name' => 'Second'])->assertSessionHasNoErrors();
    $this->actingAs($this->owner)->post(route('workspaces.store'), ['name' => 'Third'])->assertSessionHasErrors('name');

    expect(Workspace::where('owner_id', $this->owner->id)->count())->toBe(2);
});

test('owners delete a workspace after typing its name, files are queued for removal and members move on', function () {
    Queue::fake();
    $this->actingAs($this->owner)->post(route('workspaces.store'), ['name' => 'Agency']);
    $agency = Workspace::where('name', 'Agency')->sole();
    MediaAsset::factory()->create(['workspace_id' => $agency->id]);
    $member = User::factory()->withWorkspace()->create();
    $agency->addMember($member, WorkspaceRole::Editor);
    $member->switchWorkspace($agency);

    $this->actingAs($member)->delete(route('workspaces.destroy', $agency), ['name' => 'Agency'])->assertForbidden();
    $this->actingAs($this->owner)->delete(route('workspaces.destroy', $agency), ['name' => 'agency'])->assertSessionHasErrors('name');

    $this->actingAs($this->owner)->delete(route('workspaces.destroy', $agency), ['name' => 'Agency'])->assertRedirect(route('dashboard'));

    expect(Workspace::find($agency->id))->toBeNull()
        ->and($this->owner->fresh()->current_workspace_id)->toBe($this->personal->id);
    Queue::assertPushed(DeleteStoredMedia::class, 1);

    $this->actingAs($member->fresh())->get(route('dashboard'))->assertOk();
    expect($member->fresh()->current_workspace_id)->not->toBeNull();
});

test('the personal workspace and workspaces on a paid plan cannot be deleted', function () {
    $this->actingAs($this->owner)
        ->delete(route('workspaces.destroy', $this->personal), ['name' => $this->personal->name])
        ->assertSessionHasErrors('name');

    $this->actingAs($this->owner)->post(route('workspaces.store'), ['name' => 'Paid agency']);
    $agency = Workspace::where('name', 'Paid agency')->sole();
    Subscription::query()->where('workspace_id', $agency->id)->delete();
    Subscription::factory()->create(['workspace_id' => $agency->id, 'plan_id' => Plan::factory()->create(['price_monthly' => 4900])->id]);

    $this->actingAs($this->owner)
        ->delete(route('workspaces.destroy', $agency), ['name' => 'Paid agency'])
        ->assertSessionHasErrors('name');

    expect(Workspace::whereKey([$this->personal->id, $agency->id])->count())->toBe(2);
});
