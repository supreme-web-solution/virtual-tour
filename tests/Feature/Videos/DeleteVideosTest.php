<?php

use App\Enums\WorkspaceRole;
use App\Models\User;
use App\Models\VideoProject;

beforeEach(function () {
    $this->owner = User::factory()->withWorkspace()->create();
    $this->workspace = $this->owner->currentWorkspace;
});

test('several videos can be deleted at once', function () {
    $videos = VideoProject::factory()->inWorkspace($this->workspace)->count(3)->create();

    $this->actingAs($this->owner)
        ->delete(route('videos.destroy-many'), ['ids' => [$videos[0]->ulid, $videos[1]->ulid]])
        ->assertRedirect(route('videos.index'));

    expect(VideoProject::count())->toBe(1)
        ->and(VideoProject::first()->is($videos[2]))->toBeTrue();
});

test('videos from another workspace are never deleted', function () {
    $other = VideoProject::factory()->inWorkspace(User::factory()->withWorkspace()->create()->currentWorkspace)->create();

    $this->actingAs($this->owner)
        ->delete(route('videos.destroy-many'), ['ids' => [$other->ulid]])
        ->assertRedirect();

    expect($other->fresh()->trashed())->toBeFalse();
});

test('a viewer cannot delete videos and they are kept', function () {
    $viewer = User::factory()->create();
    $this->workspace->addMember($viewer, WorkspaceRole::Viewer);
    $viewer->forceFill(['current_workspace_id' => $this->workspace->id])->save();

    $video = VideoProject::factory()->inWorkspace($this->workspace)->create();

    $this->actingAs($viewer)
        ->delete(route('videos.destroy-many'), ['ids' => [$video->ulid]])
        ->assertRedirect();

    expect($video->fresh()->trashed())->toBeFalse();
});
