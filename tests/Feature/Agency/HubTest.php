<?php

use App\Enums\WorkspaceMode;
use App\Models\AgencyResource;
use App\Models\Client;
use App\Models\Invoice;
use App\Models\Prospect;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->owner = User::factory()->withWorkspace()->create();
    $this->workspace = $this->owner->currentWorkspace;
    $this->workspace->forceFill(['mode' => WorkspaceMode::Agency])->save();
});

test('the dashboard points an agency to its next step, and creators see none', function () {
    Prospect::factory()->create(['workspace_id' => $this->workspace->id]);

    $this->actingAs($this->owner)->get(route('dashboard'))->assertInertia(fn (Assert $page) => $page
        ->has('nextSteps', 6)
        ->where('nextSteps.2.done', true)
        ->where('nextSteps.5.done', false));

    $this->workspace->forceFill(['mode' => WorkspaceMode::Creator])->save();

    $this->actingAs($this->owner->fresh())->get(route('dashboard'))->assertInertia(fn (Assert $page) => $page->has('nextSteps', 0));
});

test('agencies see published resources written with their own name', function () {
    AgencyResource::query()->delete();
    AgencyResource::factory()->create(['body' => 'Hello from {agency}']);
    AgencyResource::factory()->create(['is_published' => false]);

    $this->actingAs($this->owner)->get(route('resources.index'))->assertInertia(fn (Assert $page) => $page
        ->component('resources/Index')
        ->has('resources', 1)
        ->where('resources.0.body', 'Hello from '.$this->workspace->brandName()));
});

test('a new installation already has starter resources', function () {
    expect(AgencyResource::where('category', 'guide')->count())->toBeGreaterThan(0)
        ->and(AgencyResource::where('category', 'script')->count())->toBeGreaterThan(0)
        ->and(AgencyResource::where('category', 'template')->count())->toBeGreaterThan(0);
});

test('only platform admins manage resources and see agency figures', function () {
    $this->actingAs($this->owner)->get(route('admin.resources.index'))->assertForbidden();
    $this->actingAs($this->owner)->get(route('admin.agencies'))->assertForbidden();

    $admin = User::factory()->withWorkspace()->create();
    $admin->forceFill(['is_admin' => true])->save();

    $this->actingAs($admin)->post(route('admin.resources.store'), [
        'category' => 'script', 'title' => 'New script', 'body' => 'Say hello.', 'position' => 1, 'is_published' => true,
    ])->assertSessionHasNoErrors();

    expect(AgencyResource::where('title', 'New script')->exists())->toBeTrue();
});

test('agency figures count prospects and time to the first client money', function () {
    $this->workspace->forceFill(['created_at' => now()->subDays(10)])->save();
    Prospect::factory()->create(['workspace_id' => $this->workspace->id]);
    $invoice = Invoice::factory()->create(['client_id' => Client::factory()->create(['workspace_id' => $this->workspace->id])->id]);
    $invoice->forceFill(['status' => 'paid', 'paid_at' => now()])->save();

    $admin = User::factory()->withWorkspace()->create();
    $admin->forceFill(['is_admin' => true])->save();

    $this->actingAs($admin)->get(route('admin.agencies'))->assertInertia(fn (Assert $page) => $page
        ->component('admin/Agencies')
        ->where('metrics.agencies_paid', 1)
        ->where('metrics.prospects_saved', 1)
        ->where('metrics.days_to_first_revenue', 10));
});
