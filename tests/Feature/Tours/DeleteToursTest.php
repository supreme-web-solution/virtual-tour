<?php

use App\Enums\WorkspaceRole;
use App\Models\User;
use App\Models\VirtualTour;

beforeEach(function () {
    $this->owner = User::factory()->withWorkspace()->create();
    $this->workspace = $this->owner->currentWorkspace;
});

test('several tours can be deleted at once', function () {
    $tours = VirtualTour::factory()->inWorkspace($this->workspace)->count(3)->create();

    $this->actingAs($this->owner)
        ->delete(route('tours.destroy-many'), ['ids' => [$tours[0]->ulid, $tours[1]->ulid]])
        ->assertRedirect(route('tours.index'));

    expect(VirtualTour::count())->toBe(1)
        ->and(VirtualTour::first()->is($tours[2]))->toBeTrue();
});

test('tours from another workspace are never deleted', function () {
    $other = VirtualTour::factory()->inWorkspace(User::factory()->withWorkspace()->create()->currentWorkspace)->create();

    $this->actingAs($this->owner)
        ->delete(route('tours.destroy-many'), ['ids' => [$other->ulid]])
        ->assertRedirect();

    expect($other->fresh()->trashed())->toBeFalse();
});

test('an editor cannot delete tours other people created, and they are kept', function () {
    $editor = User::factory()->create();
    $this->workspace->addMember($editor, WorkspaceRole::Editor);
    $editor->forceFill(['current_workspace_id' => $this->workspace->id])->save();

    $theirs = VirtualTour::factory()->inWorkspace($this->workspace)->create(['created_by' => $editor->id]);
    $ownersTour = VirtualTour::factory()->inWorkspace($this->workspace)->create(['created_by' => $this->owner->id]);

    $this->actingAs($editor)
        ->delete(route('tours.destroy-many'), ['ids' => [$theirs->ulid, $ownersTour->ulid]])
        ->assertRedirect();

    expect($theirs->fresh()->trashed())->toBeTrue()
        ->and($ownersTour->fresh()->trashed())->toBeFalse();
});

test('the list says which tours the viewer may delete', function () {
    VirtualTour::factory()->inWorkspace($this->workspace)->create();

    $this->actingAs($this->owner)
        ->get(route('tours.index'))
        ->assertInertia(fn ($page) => $page->where('tours.data.0.can.delete', true));
});

test('a list of tours is required', function () {
    $this->actingAs($this->owner)
        ->delete(route('tours.destroy-many'), ['ids' => []])
        ->assertSessionHasErrors('ids');
});
