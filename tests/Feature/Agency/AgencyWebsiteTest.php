<?php

use App\Enums\WorkspaceRole;
use App\Models\AgencyWebsite;
use App\Models\User;
use App\Models\WebsiteEnquiry;
use App\Models\Workspace;
use App\Notifications\NewWebsiteEnquiryNotification;
use App\Services\Agency\WebsiteContent;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->owner = User::factory()->withWorkspace()->create();
    $this->workspace = $this->owner->currentWorkspace;
    $this->workspace->forceFill([
        'name' => 'Elite Virtual Tours',
        'channel_slug' => 'elite-tours',
        'agency_profile' => ['markets' => ['hotels'], 'city' => 'Austin', 'country' => 'United States', 'email' => 'hello@elite.test'],
    ])->save();
});

function publishSite(Workspace $workspace): AgencyWebsite
{
    $website = app(WebsiteContent::class)->for($workspace);
    $website->forceFill(['published_at' => now()])->save();

    return $website;
}

function enquiry(array $overrides = []): array
{
    return [
        'kind' => 'contact',
        'name' => 'Ada Hotelier',
        'email' => 'ada@hotel.test',
        'phone' => '+1 512 555 0100',
        'message' => 'We want a tour of our hotel.',
        'hp_note' => '',
        'form_token' => Crypt::encryptString((string) now()->subMinute()->getTimestamp()),
        ...$overrides,
    ];
}

test('a published agency website is served at the agency address with content written from its profile', function () {
    publishSite($this->workspace);

    $this->get('/elite-tours')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('public/AgencySite')
            ->where('site.brand.name', 'Elite Virtual Tours')
            ->where('site.content.hero.headline', 'Let guests walk through your hotel before they book')
            ->where('site.markets.0.value', 'hotels')
            ->where('site.contact.location', 'Austin, United States')
            ->where('enquiryUrl', '/elite-tours/enquiries'));
});

test('unpublished sites and unknown addresses are not found', function () {
    app(WebsiteContent::class)->for($this->workspace);

    $this->get('/elite-tours')->assertNotFound();
    $this->get('/nobody-here')->assertNotFound();
});

test('app pages always win over agency addresses and cannot be claimed', function () {
    publishSite($this->workspace);

    $this->get('/login')->assertOk()->assertInertia(fn (Assert $page) => $page->component('auth/Login'));

    $this->actingAs($this->owner)
        ->put(route('website.update'), [...websiteForm($this->workspace), 'address' => 'dashboard'])
        ->assertSessionHasErrors('address');

    $this->actingAs($this->owner)
        ->put(route('website.update'), [...websiteForm($this->workspace), 'address' => 'pricing'])
        ->assertSessionHasErrors('address');
});

function websiteForm(Workspace $workspace): array
{
    $website = app(WebsiteContent::class)->for($workspace);

    return [
        'template' => 'classic',
        'font' => 'serif',
        'address' => $workspace->channel_slug,
        'content' => app(WebsiteContent::class)->resolve($website),
    ];
}

test('the owner edits content, design and address from the editor', function () {
    $this->actingAs($this->owner)->get(route('website.edit'))
        ->assertInertia(fn (Assert $page) => $page
            ->component('website/Index')
            ->where('website.published', false)
            ->where('website.address', 'elite-tours')
            ->has('preview.content.services.items', 4));

    $form = websiteForm($this->workspace);
    $form['address'] = 'elite-360';
    $form['content']['hero']['headline'] = 'Hotels that sell rooms before guests arrive';
    $form['content']['testimonials'] = ['enabled' => true, 'items' => [['quote' => 'Bookings went up.', 'author' => 'Grand Hotel', 'role' => 'Manager']]];
    $form['content']['layout']['order'] = ['portfolio', 'services', 'industries', 'about', 'testimonials', 'booking', 'contact'];
    $form['content']['about']['enabled'] = false;

    $this->actingAs($this->owner)->put(route('website.update'), $form)->assertSessionHasNoErrors();

    $website = $this->workspace->fresh()->website;
    $content = app(WebsiteContent::class)->resolve($website);

    expect($website->template->value)->toBe('classic')
        ->and($website->font)->toBe('serif')
        ->and($this->workspace->fresh()->channel_slug)->toBe('elite-360')
        ->and($content['hero']['headline'])->toBe('Hotels that sell rooms before guests arrive')
        ->and($content['testimonials']['items'][0]['author'])->toBe('Grand Hotel')
        ->and($content['layout']['order'][0])->toBe('portfolio')
        ->and($content['about']['enabled'])->toBeFalse();
});

test('a workspace without an address gets one suggested from its name', function () {
    $this->workspace->forceFill(['channel_slug' => null])->save();

    $this->actingAs($this->owner)->get(route('website.edit'))
        ->assertInertia(fn (Assert $page) => $page->where('website.address', 'elite-virtual-tours')->where('website.url', null));
});

test('the editor rejects bad content', function () {
    $form = websiteForm($this->workspace);
    $form['template'] = 'neon';
    $form['content']['hero']['headline'] = '';
    $form['content']['services']['items'] = array_fill(0, 7, ['title' => 'Tours', 'description' => '']);
    $form['content']['socials']['facebook'] = 'not a link';

    $this->actingAs($this->owner)->put(route('website.update'), $form)
        ->assertSessionHasErrors(['template', 'content.hero.headline', 'content.services.items', 'content.socials.facebook']);
});

test('publishing takes the site live and unpublishing takes it down', function () {
    $this->actingAs($this->owner)->post(route('website.publish'), ['published' => true]);
    $this->get('/elite-tours')->assertOk();

    $this->actingAs($this->owner)->post(route('website.publish'), ['published' => false]);
    $this->get('/elite-tours')->assertNotFound();
});

test('only owners and admins can open the website editor', function () {
    $editor = User::factory()->create();
    $this->workspace->addMember($editor, WorkspaceRole::Editor);
    $editor->switchWorkspace($this->workspace);

    $this->actingAs($editor)->get(route('website.edit'))->assertForbidden();
    $this->actingAs($editor)->post(route('website.publish'), ['published' => true])->assertForbidden();
});

test('visitors send messages and booking requests, and the owner is emailed', function () {
    Notification::fake();
    publishSite($this->workspace);

    $this->from('/elite-tours')->post('/elite-tours/enquiries', enquiry())->assertRedirect('/elite-tours');
    $this->post('/elite-tours/enquiries', enquiry([
        'kind' => 'booking',
        'message' => '',
        'company' => 'Grand Hotel',
        'business_type' => 'hotels',
        'preferred_date' => now()->addWeek()->toDateString(),
    ]))->assertSessionHasNoErrors();

    expect(WebsiteEnquiry::where('workspace_id', $this->workspace->id)->pluck('kind')->all())->toBe(['contact', 'booking']);
    Notification::assertSentToTimes($this->owner, NewWebsiteEnquiryNotification::class, 2);

    $this->actingAs($this->owner)->get(route('website.edit', ['tab' => 'enquiries']))
        ->assertInertia(fn (Assert $page) => $page->where('tab', 'enquiries')->has('enquiries', 2));
});

test('a mail failure does not lose the enquiry or fail the visitor', function () {
    publishSite($this->workspace);
    Notification::shouldReceive('send')->once()->andThrow(new RuntimeException('Mail is down'));

    $this->from('/elite-tours')->post('/elite-tours/enquiries', enquiry())
        ->assertRedirect('/elite-tours')
        ->assertSessionHasNoErrors();

    expect(WebsiteEnquiry::count())->toBe(1);
});

test('bots and offline sites cannot send enquiries', function () {
    Notification::fake();

    $this->post('/elite-tours/enquiries', enquiry())->assertNotFound();

    publishSite($this->workspace);

    $this->post('/elite-tours/enquiries', enquiry(['hp_note' => 'buy now']))->assertSessionHasErrors('hp_note');
    $this->post('/elite-tours/enquiries', enquiry(['form_token' => Crypt::encryptString((string) now()->getTimestamp())]))->assertSessionHasErrors('message');
    $this->post('/elite-tours/enquiries', enquiry(['message' => '']))->assertSessionHasErrors('message');

    expect(WebsiteEnquiry::count())->toBe(0);
    Notification::assertNothingSent();
});

test('enquiries can be marked read only from their own workspace', function () {
    $enquiry = WebsiteEnquiry::factory()->create(['workspace_id' => $this->workspace->id]);
    $other = WebsiteEnquiry::factory()->create();

    $this->actingAs($this->owner)->patch(route('website.enquiries.read', $enquiry), ['read' => true]);
    $this->actingAs($this->owner)->patch(route('website.enquiries.read', $other), ['read' => true])->assertNotFound();

    expect($enquiry->fresh()->read_at)->not->toBeNull()
        ->and($other->fresh()->read_at)->toBeNull();
});

test('launching an agency from the wizard puts its website live', function () {
    $user = User::factory()->needsOnboarding()->create();

    $this->actingAs($user)->post(route('onboarding.store'), [
        'name' => 'Sunrise Tours',
        'markets' => ['real_estate'],
        'country' => 'Ghana',
        'currency' => 'GHS',
    ]);

    $this->get('/sunrise-tours')->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('site.content.hero.headline', 'Sell properties faster with immersive 360° tours'));
});
