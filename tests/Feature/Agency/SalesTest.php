<?php

use App\Enums\ProspectSource;
use App\Enums\ProspectStage;
use App\Enums\WorkspaceRole;
use App\Models\Client;
use App\Models\Property;
use App\Models\Prospect;
use App\Models\ServicePackage;
use App\Models\User;
use App\Models\WebsiteEnquiry;
use App\Services\Agency\WebsiteContent;
use Illuminate\Http\UploadedFile;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->owner = User::factory()->withWorkspace()->create();
    $this->workspace = $this->owner->currentWorkspace;
    $this->workspace->forceFill(['channel_slug' => 'elite-tours', 'agency_profile' => ['currency' => 'GBP', 'markets' => ['hotels']]])->save();
    $this->editor = User::factory()->create();
    $this->workspace->addMember($this->editor, WorkspaceRole::Editor);
    $this->editor->switchWorkspace($this->workspace);
});

function packageData(array $overrides = []): array
{
    return [
        'name' => 'Professional tour',
        'description' => 'Up to 20 scenes with a floor plan.',
        'price' => 1500.5,
        'currency' => 'GBP',
        'billing' => 'one_off',
        'scenes' => 20,
        'includes_hotspots' => true,
        'includes_floor_plan' => true,
        'includes_branding' => true,
        'delivery_days' => 7,
        'hosting_months' => 12,
        'add_ons' => [['name' => 'Drone photos', 'price' => 200]],
        'is_featured' => true,
        'is_active' => true,
        ...$overrides,
    ];
}

function prospectData(array $overrides = []): array
{
    return [
        'name' => 'Grand Hotel',
        'category' => 'hotels',
        'email' => 'manager@grand.test',
        'tour_status' => 'no_tour',
        'stage' => 'new',
        'deal_value' => 2500,
        ...$overrides,
    ];
}

test('owners create, edit, reorder and delete packages, and prices are stored in cents', function () {
    $this->actingAs($this->owner)->post(route('packages.store'), packageData())->assertSessionHasNoErrors();
    $this->actingAs($this->owner)->post(route('packages.store'), packageData(['name' => 'Starter', 'add_ons' => []]));

    $professional = ServicePackage::where('name', 'Professional tour')->firstOrFail();
    expect($professional->price_cents)->toBe(150050)
        ->and($professional->add_ons)->toBe([['name' => 'Drone photos', 'price_cents' => 20000]]);

    $this->actingAs($this->owner)->patch(route('packages.move', ServicePackage::where('name', 'Starter')->first()), ['direction' => 'up']);
    $this->actingAs($this->owner)->get(route('packages.index'))
        ->assertInertia(fn (Assert $page) => $page->component('packages/Index')
            ->where('packages.0.name', 'Starter')
            ->where('currency', 'GBP'));

    $this->actingAs($this->owner)->put(route('packages.update', $professional), packageData(['price' => 900]));
    expect($professional->fresh()->price_cents)->toBe(90000);

    $this->actingAs($this->owner)->delete(route('packages.destroy', $professional));
    expect(ServicePackage::count())->toBe(1);
});

test('package prices must be valid and only owners and admins change packages', function () {
    $this->actingAs($this->owner)->post(route('packages.store'), packageData(['price' => -1, 'currency' => 'XYZ', 'add_ons' => [['name' => '', 'price' => 5]]]))
        ->assertSessionHasErrors(['price', 'currency', 'add_ons.0.name']);

    $this->actingAs($this->editor)->get(route('packages.index'))->assertOk();
    $this->actingAs($this->editor)->post(route('packages.store'), packageData())->assertForbidden();

    $other = ServicePackage::factory()->create();
    $this->actingAs($this->owner)->put(route('packages.update', $other), packageData())->assertNotFound();
});

test('active packages show on the agency website pricing section', function () {
    ServicePackage::factory()->create(['workspace_id' => $this->workspace->id, 'name' => 'Starter']);
    ServicePackage::factory()->hidden()->create(['workspace_id' => $this->workspace->id, 'name' => 'Secret']);
    app(WebsiteContent::class)->for($this->workspace)->forceFill(['published_at' => now()])->save();

    $this->get('/elite-tours')->assertInertia(fn (Assert $page) => $page
        ->has('site.packages', 1)
        ->where('site.packages.0.name', 'Starter')
        ->where('site.content.layout.order.5', 'pricing'));
});

test('a saved website gets the new pricing section slotted in after the portfolio', function () {
    $website = app(WebsiteContent::class)->for($this->workspace);
    $content = $website->content;
    $content['layout']['order'] = ['contact', 'portfolio', 'services', 'industries', 'about', 'testimonials', 'booking'];
    $website->forceFill(['content' => $content])->save();

    expect(app(WebsiteContent::class)->resolve($website->fresh())['layout']['order'])
        ->toBe(['contact', 'featured', 'portfolio', 'pricing', 'services', 'industries', 'process', 'about', 'testimonials', 'faq', 'booking']);
});

test('team members add prospects and the list filters by stage, category and owner', function () {
    $this->actingAs($this->editor)->post(route('prospects.store'), prospectData(['assigned_to' => $this->editor->id]))->assertSessionHasNoErrors();
    Prospect::factory()->create(['workspace_id' => $this->workspace->id, 'name' => 'Sunny Homes', 'category' => 'real_estate', 'stage' => ProspectStage::Contacted]);
    Prospect::factory()->create(['name' => 'Someone Else']);

    $prospect = Prospect::where('name', 'Grand Hotel')->firstOrFail();
    expect($prospect->deal_value_cents)->toBe(250000)
        ->and($prospect->assigned_to)->toBe($this->editor->id)
        ->and($prospect->source)->toBe(ProspectSource::Manual);

    $this->actingAs($this->editor)->get(route('prospects.index'))
        ->assertInertia(fn (Assert $page) => $page->component('prospects/Index')
            ->where('total', 2)
            ->where('stageCounts.contacted', 1)
            ->has('prospects.data', 2));

    $this->actingAs($this->editor)->get(route('prospects.index', ['stage' => 'contacted']))
        ->assertInertia(fn (Assert $page) => $page->has('prospects.data', 1)->where('prospects.data.0.name', 'Sunny Homes'));

    $this->actingAs($this->editor)->get(route('prospects.index', ['assigned' => 'me', 'category' => 'hotels']))
        ->assertInertia(fn (Assert $page) => $page->has('prospects.data', 1)->where('prospects.data.0.name', 'Grand Hotel'));

    $this->actingAs($this->editor)->get(route('prospects.index', ['search' => 'sunny']))
        ->assertInertia(fn (Assert $page) => $page->has('prospects.data', 1));
});

test('prospects can only be assigned to workspace members', function () {
    $outsider = User::factory()->create();

    $this->actingAs($this->owner)->post(route('prospects.store'), prospectData(['assigned_to' => $outsider->id]))
        ->assertSessionHasErrors('assigned_to');
});

test('bulk actions change stage, assign and delete only this workspace\'s prospects', function () {
    $mine = Prospect::factory()->count(3)->create(['workspace_id' => $this->workspace->id]);
    $theirs = Prospect::factory()->create();
    $ids = [...$mine->pluck('ulid')->all(), $theirs->ulid];

    $this->actingAs($this->editor)->post(route('prospects.bulk'), ['ids' => $ids, 'action' => 'stage', 'stage' => 'qualified']);
    $this->actingAs($this->editor)->post(route('prospects.bulk'), ['ids' => $ids, 'action' => 'assign', 'assigned_to' => $this->owner->id]);

    expect(Prospect::where('workspace_id', $this->workspace->id)->where('stage', 'qualified')->where('assigned_to', $this->owner->id)->count())->toBe(3)
        ->and($theirs->fresh()->stage)->toBe(ProspectStage::New);

    $this->actingAs($this->editor)->post(route('prospects.bulk'), ['ids' => $ids, 'action' => 'delete']);

    expect(Prospect::where('workspace_id', $this->workspace->id)->count())->toBe(0)
        ->and($theirs->fresh())->not->toBeNull();
});

test('viewers can see prospects but not change them', function () {
    $viewer = User::factory()->create();
    $this->workspace->addMember($viewer, WorkspaceRole::Viewer);
    $viewer->switchWorkspace($this->workspace);

    $this->actingAs($viewer)->get(route('prospects.index'))->assertOk();
    $this->actingAs($viewer)->post(route('prospects.store'), prospectData())->assertForbidden();
});

test('a CSV import maps columns by heading, guesses categories and skips duplicates', function () {
    Prospect::factory()->create(['workspace_id' => $this->workspace->id, 'name' => 'Grand Hotel', 'phone' => '+1 512 1']);

    $csv = "Business Name,Phone,Website,Category,Rating,Reviews,City,Favourite colour\n".
        "Grand Hotel,+1 512 1,,Hotel,4.5,120,Austin,Blue\n".
        "Sunny Realtors,+1 512 2,sunny.test,Real Estate Agency,4.8,\"1,204\",Dallas,Green\n".
        ",+1 512 3,,,,,,\n".
        "Bistro Nine,,,Restaurant,9,,Austin,Red\n";
    $file = UploadedFile::fake()->createWithContent('prospects.csv', $csv);

    $this->actingAs($this->editor)->post(route('prospects.import'), ['file' => $file])->assertSessionHasNoErrors();

    $sunny = Prospect::where('name', 'Sunny Realtors')->firstOrFail();
    $bistro = Prospect::where('name', 'Bistro Nine')->firstOrFail();

    expect(Prospect::where('workspace_id', $this->workspace->id)->count())->toBe(3)
        ->and($sunny->category)->toBe('real_estate')
        ->and($sunny->website)->toBe('https://sunny.test')
        ->and($sunny->reviews_count)->toBe(1204)
        ->and((float) $sunny->rating)->toBe(4.8)
        ->and($sunny->source)->toBe(ProspectSource::Import)
        ->and($bistro->category)->toBe('restaurants')
        ->and($bistro->rating)->toBeNull();
});

test('a CSV without a name column is refused', function () {
    $file = UploadedFile::fake()->createWithContent('prospects.csv', "Phone,Email\n123,a@b.test\n");

    $this->actingAs($this->editor)->post(route('prospects.import'), ['file' => $file])->assertStatus(422);
});

test('the Excel template downloads and can be imported straight back', function () {
    $response = $this->actingAs($this->editor)->get(route('prospects.import.template', 'xlsx'))->assertOk();
    $path = $response->baseResponse->getFile()->getPathname();
    $upload = new UploadedFile($path, 'prospects-template.xlsx', null, null, true);

    $this->actingAs($this->editor)->post(route('prospects.import'), ['file' => $upload])->assertSessionHasNoErrors();

    $hotel = Prospect::where('workspace_id', $this->workspace->id)->where('name', 'Seaside Boutique Hotel')->firstOrFail();

    expect(Prospect::where('workspace_id', $this->workspace->id)->count())->toBe(2)
        ->and($hotel->email)->toBe('jordan@seasidehotel.example')
        ->and($hotel->category)->toBe('hotels')
        ->and((float) $hotel->rating)->toBe(4.6)
        ->and($hotel->reviews_count)->toBe(312);
});

test('the CSV template downloads with the expected headings', function () {
    $csv = $this->actingAs($this->editor)->get(route('prospects.import.template', 'csv'))
        ->assertOk()
        ->assertHeader('content-type', 'text/csv; charset=UTF-8')
        ->streamedContent();

    expect($csv)->toContain('"Business name","Contact name",Email,Phone,Website');
    $this->actingAs($this->editor)->get('/prospects/import/template/pdf')->assertNotFound();
});

test('an unsupported file type is refused', function () {
    $file = UploadedFile::fake()->createWithContent('prospects.pdf', 'not a spreadsheet');

    $this->actingAs($this->editor)->post(route('prospects.import'), ['file' => $file])->assertSessionHasErrors('file');
});

test('the export downloads the filtered prospects as CSV', function () {
    Prospect::factory()->create(['workspace_id' => $this->workspace->id, 'name' => 'Grand Hotel', 'stage' => ProspectStage::Won]);
    Prospect::factory()->create(['workspace_id' => $this->workspace->id, 'name' => 'Sunny Homes']);
    Prospect::factory()->create(['name' => 'Not Ours']);

    $csv = $this->actingAs($this->editor)->get(route('prospects.export', ['stage' => 'won']))
        ->assertOk()
        ->assertHeader('content-type', 'text/csv; charset=UTF-8')
        ->streamedContent();

    expect($csv)->toContain('Grand Hotel')->toContain(',Won,')
        ->not->toContain('Sunny Homes')
        ->not->toContain('Not Ours');
});

test('winning a prospect makes it a client with the same details', function () {
    $prospect = Prospect::factory()->create([
        'workspace_id' => $this->workspace->id,
        'name' => 'Grand Hotel',
        'contact_name' => 'Ada',
        'email' => 'ada@grand.test',
        'notes' => 'Wants 3 floors.',
    ]);

    $this->actingAs($this->editor)->post(route('prospects.convert', $prospect))
        ->assertRedirect(route('clients.show', Client::firstOrFail()));

    $client = Client::firstOrFail();
    expect($client->workspace_id)->toBe($this->workspace->id)
        ->and($client->only(['name', 'contact_name', 'email', 'notes']))->toBe(['name' => 'Grand Hotel', 'contact_name' => 'Ada', 'email' => 'ada@grand.test', 'notes' => 'Wants 3 floors.'])
        ->and($prospect->fresh()->stage)->toBe(ProspectStage::Won)
        ->and($prospect->fresh()->client_id)->toBe($client->id);

    $this->actingAs($this->editor)->post(route('prospects.convert', $prospect));
    expect(Client::count())->toBe(1);
});

test('a website enquiry becomes a prospect once', function () {
    $enquiry = WebsiteEnquiry::factory()->create([
        'workspace_id' => $this->workspace->id,
        'kind' => 'booking',
        'name' => 'Ada',
        'company' => 'Grand Hotel',
        'email' => 'ada@grand.test',
        'business_type' => 'hotels',
        'message' => 'Three floors.',
    ]);

    $this->actingAs($this->editor)->post(route('website.enquiries.prospect', $enquiry))->assertRedirect();
    $this->actingAs($this->editor)->post(route('website.enquiries.prospect', $enquiry));

    $prospect = Prospect::sole();
    expect($prospect->name)->toBe('Grand Hotel')
        ->and($prospect->contact_name)->toBe('Ada')
        ->and($prospect->stage)->toBe(ProspectStage::Responded)
        ->and($prospect->source)->toBe(ProspectSource::Website)
        ->and($prospect->notes)->toContain('Booking request')->toContain('Three floors.')
        ->and($enquiry->fresh()->read_at)->not->toBeNull();
});

test('clients are listed with their properties and properties can be linked and unlinked', function () {
    $client = Client::factory()->create(['workspace_id' => $this->workspace->id, 'name' => 'Grand Hotel']);
    $property = Property::factory()->create(['workspace_id' => $this->workspace->id]);
    $otherWorkspaceProperty = Property::factory()->create();

    $this->actingAs($this->editor)->patch(route('clients.properties', $client), ['attach' => [$property->ulid]])->assertSessionHasNoErrors();
    $this->actingAs($this->editor)->patch(route('clients.properties', $client), ['attach' => [$otherWorkspaceProperty->ulid]])->assertSessionHasErrors('attach.0');

    $this->actingAs($this->editor)->get(route('clients.index'))
        ->assertInertia(fn (Assert $page) => $page->component('clients/Index')->where('clients.data.0.properties_count', 1));

    $this->actingAs($this->editor)->get(route('clients.show', $client))
        ->assertInertia(fn (Assert $page) => $page->component('clients/Show')->has('properties', 1)->has('unassignedProperties', 0));

    $this->actingAs($this->editor)->patch(route('clients.properties', $client), ['detach' => $property->ulid]);
    expect($property->fresh()->client_id)->toBeNull();
});

test('editors manage clients but only owners and admins delete them, keeping properties', function () {
    $this->actingAs($this->editor)->post(route('clients.store'), ['name' => 'Sunny Homes', 'email' => 'not-an-email'])->assertSessionHasErrors('email');
    $this->actingAs($this->editor)->post(route('clients.store'), ['name' => 'Sunny Homes']);

    $client = Client::sole();
    $property = Property::factory()->create(['workspace_id' => $this->workspace->id, 'client_id' => $client->id]);

    $this->actingAs($this->editor)->delete(route('clients.destroy', $client))->assertForbidden();
    $this->actingAs($this->owner)->delete(route('clients.destroy', $client))->assertRedirect(route('clients.index'));

    expect(Client::count())->toBe(0)
        ->and($property->fresh()->client_id)->toBeNull();

    $this->actingAs($this->owner)->get(route('clients.show', Client::factory()->create()))->assertNotFound();
});
