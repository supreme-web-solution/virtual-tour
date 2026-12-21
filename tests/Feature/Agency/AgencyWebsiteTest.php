<?php

use App\Enums\TourVisibility;
use App\Enums\WorkspaceRole;
use App\Models\AgencyWebsite;
use App\Models\TourScene;
use App\Models\User;
use App\Models\VirtualTour;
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

test('the site is several pages, and the menu only lists pages that have something to show', function () {
    publishSite($this->workspace);

    $this->get('/elite-tours')->assertOk()->assertInertia(fn (Assert $page) => $page
        ->where('page', 'home')
        ->where('site.pages', [
            ['key' => 'home', 'label' => 'Home', 'href' => '/elite-tours'],
            ['key' => 'services', 'label' => 'Services', 'href' => '/elite-tours/services'],
            ['key' => 'about', 'label' => 'About', 'href' => '/elite-tours/about'],
            ['key' => 'contact', 'label' => 'Contact', 'href' => '/elite-tours/contact'],
        ]));

    $this->get('/elite-tours/services')->assertOk()->assertInertia(fn (Assert $page) => $page->component('public/AgencySite')->where('page', 'services'));
    $this->get('/elite-tours/contact')->assertOk()->assertInertia(fn (Assert $page) => $page->where('page', 'contact'));
    $this->get('/elite-tours/about')->assertOk()->assertSee('About · Elite Virtual Tours', false);
});

test('a page with nothing to show, or that does not exist, is not found', function () {
    publishSite($this->workspace);

    // No public tours and no packages yet.
    $this->get('/elite-tours/gallery')->assertNotFound();
    $this->get('/elite-tours/pricing')->assertNotFound();
    $this->get('/elite-tours/nope')->assertNotFound();

    $website = $this->workspace->fresh()->website;
    $content = app(WebsiteContent::class)->resolve($website);
    $content['about'] = [...$content['about'], 'enabled' => false];
    $website->update(['content' => $content]);

    $this->get('/elite-tours/about')->assertNotFound();
});

test('each template starts with its own mix of layouts, and the editor can change any of them', function () {
    $content = app(WebsiteContent::class)->resolve(publishSite($this->workspace));

    expect($content['design']['variants']['hero'])->toBe('immersive')
        ->and($content['design']['nav'])->toMatchArray(['layout' => 'left', 'style' => 'underline'])
        ->and($content['design']['footer']['variant'])->toBe('columns');

    $form = websiteForm($this->workspace);
    $form['template'] = 'midnight';
    $form['content']['design'] = ['variants' => ['hero' => 'split', 'services' => 'rows'], 'nav' => ['style' => 'pill', 'sticky' => false], 'footer' => ['variant' => 'minimal']];

    $this->actingAs($this->owner)->put(route('website.update'), $form)->assertSessionHasNoErrors();

    $saved = app(WebsiteContent::class)->resolve($this->workspace->fresh()->website);

    expect($saved['design']['variants'])->toMatchArray(['hero' => 'split', 'services' => 'rows', 'process' => 'timeline'])
        ->and($saved['design']['nav'])->toMatchArray(['layout' => 'split', 'style' => 'pill', 'sticky' => false, 'overlay' => true])
        ->and($saved['design']['footer']['variant'])->toBe('minimal');
});

test('layouts that are not offered are refused', function () {
    $form = websiteForm($this->workspace);
    $form['content']['design'] = ['variants' => ['hero' => 'spinning'], 'nav' => ['style' => 'neon'], 'footer' => ['variant' => 'huge']];

    $this->actingAs($this->owner)->put(route('website.update'), $form)
        ->assertSessionHasErrors(['content.design.variants.hero', 'content.design.nav.style', 'content.design.footer.variant']);
});

test('the new sections can be edited and are limited', function () {
    $form = websiteForm($this->workspace);
    $form['content']['process']['items'] = [['title' => 'Book', 'description' => 'Pick a day.']];
    $form['content']['faq']['items'] = [['title' => 'How long?', 'description' => 'A few hours.']];
    $form['content']['cta']['title'] = 'Book your shoot';

    $this->actingAs($this->owner)->put(route('website.update'), $form)->assertSessionHasNoErrors();

    $saved = app(WebsiteContent::class)->resolve($this->workspace->fresh()->website);
    expect($saved['process']['items'])->toHaveCount(1)->and($saved['faq']['items'][0]['title'])->toBe('How long?')->and($saved['cta']['title'])->toBe('Book your shoot');

    $form['content']['faq']['items'] = array_fill(0, 9, ['title' => 'Q', 'description' => 'A']);
    $this->put(route('website.update'), $form)->assertSessionHasErrors('content.faq.items');
});

test('the gallery page lists every public tour, and the home page features the ones the agency picked', function () {
    publishSite($this->workspace);
    $tours = VirtualTour::factory()->count(4)->inWorkspace($this->workspace)->published(TourVisibility::Public)->create();
    VirtualTour::factory()->inWorkspace($this->workspace)->published(TourVisibility::Unlisted)->create(['title' => 'Hidden Loft']);

    $this->get('/elite-tours/gallery')->assertOk()->assertInertia(fn (Assert $page) => $page
        ->where('page', 'gallery')
        ->has('site.tours', 4)
        ->where('site.pages.1.key', 'services')
        ->where('site.pages.2.key', 'gallery'));

    // Without a choice the newest three are shown.
    $this->get('/elite-tours')->assertInertia(fn (Assert $page) => $page->has('site.featured_tours', 3));

    $form = websiteForm($this->workspace);
    $form['content']['featured']['tour_ids'] = [$tours[0]->public_id, 'not-a-tour'];
    $this->actingAs($this->owner)->put(route('website.update'), $form)->assertSessionHasNoErrors();

    $this->get('/elite-tours')->assertInertia(fn (Assert $page) => $page
        ->has('site.featured_tours', 1)
        ->where('site.featured_tours.0.id', $tours[0]->public_id));

    $form['content']['featured']['tour_ids'] = $tours->take(4)->pluck('public_id')->all();
    $this->put(route('website.update'), $form)->assertSessionHasErrors('content.featured.tour_ids');

    $this->actingAs($this->owner)->get(route('website.edit'))
        ->assertInertia(fn (Assert $page) => $page->has('tourOptions', 5));
});

test('a featured tour without a cover shows its first scene instead', function () {
    publishSite($this->workspace);
    $tour = VirtualTour::factory()->inWorkspace($this->workspace)->published(TourVisibility::Public)->create(['cover_asset_id' => null]);
    $scene = TourScene::factory()->forTour($tour)->create();

    $this->get('/elite-tours')->assertInertia(fn (Assert $page) => $page
        ->has('site.featured_tours', 1)
        ->where('site.featured_tours.0.cover_url', $scene->mediaAsset->thumbnail_url));
});
