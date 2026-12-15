<?php

use App\Contracts\AI\StructuredOutputProvider;
use App\Enums\ActivityType;
use App\Enums\GenerationStatus;
use App\Enums\ProposalStatus;
use App\Enums\ProspectStage;
use App\Enums\WorkspaceRole;
use App\Mail\ProposalMail;
use App\Models\AiGeneration;
use App\Models\Client;
use App\Models\CrmActivity;
use App\Models\Proposal;
use App\Models\Prospect;
use App\Models\ServicePackage;
use App\Models\User;
use App\Notifications\ProposalAnsweredNotification;
use App\Services\Credits\CreditService;
use App\Support\MailFailure;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Fakes\FakeStructuredOutputProvider;

beforeEach(function () {
    $this->owner = User::factory()->withWorkspace()->create();
    $this->workspace = $this->owner->currentWorkspace;
    $this->workspace->forceFill(['name' => 'Elite Tours', 'agency_profile' => ['currency' => 'GBP']])->save();
    $this->prospect = Prospect::factory()->create([
        'workspace_id' => $this->workspace->id,
        'name' => 'Grand Hotel',
        'contact_name' => 'Ada',
        'email' => 'ada@grand.test',
        'stage' => ProspectStage::Qualified,
    ]);
    $this->package = ServicePackage::factory()->create([
        'workspace_id' => $this->workspace->id,
        'name' => 'Pro tour',
        'price_cents' => 90000,
        'currency' => 'USD',
        'scenes' => 25,
        'includes_floor_plan' => true,
        'delivery_days' => 7,
    ]);
});

function sentProposal(array $attributes = []): Proposal
{
    return Proposal::factory()->forProspect(test()->prospect)->sent()->create(['user_id' => test()->owner->id, ...$attributes]);
}

test('a proposal starts from a prospect and a package', function () {
    $this->actingAs($this->owner)->post(route('proposals.store'), ['prospect' => $this->prospect->ulid, 'package' => $this->package->ulid])
        ->assertRedirect(route('proposals.edit', Proposal::sole()));

    $proposal = Proposal::sole();
    expect($proposal->status)->toBe(ProposalStatus::Draft)
        ->and($proposal->title)->toBe('Virtual tour proposal for Grand Hotel')
        ->and($proposal->recipient_email)->toBe('ada@grand.test')
        ->and($proposal->currency)->toBe('USD')
        ->and($proposal->total_cents)->toBe(90000)
        ->and($proposal->items[0]['name'])->toBe('Pro tour')
        ->and($proposal->sections()['scope'])->toContain('Photograph up to 25 360° scenes', 'Add a floor plan that shows where each scene is')
        ->and($proposal->sections()['timeline'])->toContain('7 days')
        ->and(strlen($proposal->token))->toBe(40);

    $this->actingAs($this->owner)->get(route('proposals.edit', $proposal))
        ->assertInertia(fn (Assert $page) => $page->component('proposals/Edit')
            ->where('proposal.for.name', 'Grand Hotel')
            ->where('proposal.public_url', $proposal->publicUrl())
            ->where('agency.name', 'Elite Tours'));
});

test('saving a proposal keeps its items and works out the total', function () {
    $proposal = Proposal::factory()->forProspect($this->prospect)->create();

    $this->actingAs($this->owner)->put(route('proposals.update', $proposal), [
        'title' => 'Tour for Grand Hotel',
        'recipient_name' => 'Ada Obi',
        'recipient_email' => 'ada@grand.test',
        'valid_until' => now()->addWeek()->toDateString(),
        'currency' => 'usd',
        'content' => ['overview' => ' Hello ', 'scope' => ['Shoot', '', ' Edit '], 'deliverables' => []],
        'items' => [
            ['name' => 'Tour', 'description' => '', 'price_cents' => 100000],
            ['name' => 'Floor plan', 'description' => 'Drawn by us', 'price_cents' => 25000],
        ],
    ])->assertSessionHasNoErrors();

    $proposal->refresh();
    expect($proposal->total_cents)->toBe(125000)
        ->and($proposal->currency)->toBe('USD')
        ->and($proposal->sections()['overview'])->toBe('Hello')
        ->and($proposal->sections()['scope'])->toBe(['Shoot', 'Edit'])
        ->and($proposal->items[0]['description'])->toBeNull();

    $this->actingAs($this->owner)->put(route('proposals.update', $proposal), ['title' => 'X', 'currency' => 'USD', 'content' => [], 'items' => []])
        ->assertSessionHasErrors('items');
});

test('the AI writes the text for credits without touching the saved proposal', function () {
    app(CreditService::class)->grant($this->workspace->id, 5, 'Test');
    $proposal = Proposal::factory()->forProspect($this->prospect)->create(['service_package_id' => $this->package->id]);
    app()->instance(StructuredOutputProvider::class, $ai = new FakeStructuredOutputProvider([
        'overview' => 'Grand Hotel wants more direct bookings.',
        'solution' => 'A full tour of rooms and the pool.',
        'scope' => ['Shoot 25 scenes', ' ', 'Add hotspots'],
        'deliverables' => ['Hosted tour'],
        'timeline' => 'Seven days.',
        'payment_terms' => 'Half up front.',
        'terms' => 'Plain terms.',
    ]));

    $this->actingAs($this->owner)->post(route('proposals.write', $proposal), ['extra' => 'Mention the rooftop bar.'])
        ->assertSessionHasNoErrors()
        ->assertInertiaFlash('proposalDraft.overview', 'Grand Hotel wants more direct bookings.')
        ->assertInertiaFlash('proposalDraft.scope', ['Shoot 25 scenes', 'Add hotspots']);

    expect(AiGeneration::sole()->status)->toBe(GenerationStatus::Completed)
        ->and(app(CreditService::class)->available($this->workspace->id))->toBe(3)
        ->and($ai->requests[0]->prompt)->toContain('Grand Hotel')->toContain('Pro tour')->toContain('rooftop bar')
        ->and($proposal->fresh()->sections()['overview'])->not->toContain('direct bookings');
});

test('emailing a proposal sends the link and moves the prospect on', function () {
    Mail::fake();
    $proposal = Proposal::factory()->forProspect($this->prospect)->create(['recipient_email' => 'ada@grand.test', 'title' => 'Your tour']);

    $this->actingAs($this->owner)->post(route('proposals.send', $proposal), ['via' => 'email', 'message' => 'Hi Ada, here it is.'])
        ->assertSessionHasNoErrors();

    Mail::assertSent(ProposalMail::class, fn (ProposalMail $mail): bool => $mail->hasTo('ada@grand.test')
        && $mail->proposalUrl === $proposal->publicUrl()
        && $mail->agencyName === 'Elite Tours'
        && $mail->messageBody === 'Hi Ada, here it is.'
        && $mail->pdfName === 'your-tour.pdf'
        && str_starts_with((string) $mail->pdf, '%PDF'));

    expect($proposal->fresh()->status)->toBe(ProposalStatus::Sent)
        ->and($this->prospect->fresh()->stage)->toBe(ProspectStage::ProposalSent)
        ->and(CrmActivity::where('type', ActivityType::ProposalSent)->count())->toBe(1);
});

test('sharing the link marks a draft as sent without emailing', function () {
    Mail::fake();
    $proposal = Proposal::factory()->forProspect($this->prospect)->create(['recipient_email' => null]);

    $this->actingAs($this->owner)->post(route('proposals.send', $proposal), ['via' => 'email'])->assertSessionHasErrors('via');
    $this->actingAs($this->owner)->post(route('proposals.send', $proposal), ['via' => 'link'])->assertSessionHasNoErrors();

    Mail::assertNothingSent();
    expect($proposal->fresh()->status)->toBe(ProposalStatus::Sent);
});

test('the business opening the link is tracked, but the team previewing it is not', function () {
    $draft = Proposal::factory()->forProspect($this->prospect)->create();
    $this->get(route('proposals.public', $draft->token))->assertNotFound();
    $this->actingAs($this->owner)->get(route('proposals.public', $draft->token))
        ->assertInertia(fn (Assert $page) => $page->component('public/Proposal')->where('preview', true));

    $proposal = sentProposal();
    $this->actingAs($this->owner)->get(route('proposals.public', $proposal->token))->assertOk();
    expect($proposal->fresh()->view_count)->toBe(0);

    auth()->logout();
    $this->get(route('proposals.public', $proposal->token))
        ->assertInertia(fn (Assert $page) => $page->where('proposal.business', 'Grand Hotel')->where('preview', false));
    $this->get(route('proposals.public', $proposal->token))->assertOk();

    $proposal->refresh();
    expect($proposal->status)->toBe(ProposalStatus::Viewed)
        ->and($proposal->view_count)->toBe(2)
        ->and($proposal->first_viewed_at)->not->toBeNull()
        ->and(CrmActivity::where('type', ActivityType::ProposalViewed)->count())->toBe(1);
});

test('accepting makes the prospect a client and tells the agency', function () {
    Notification::fake();
    $proposal = sentProposal();

    $this->post(route('proposals.public.accept', $proposal->token), ['name' => 'Ada Obi', 'agree' => '0'])->assertSessionHasErrors('agree');
    $this->post(route('proposals.public.accept', $proposal->token), ['name' => 'Ada Obi', 'agree' => '1'])->assertSessionHasNoErrors();

    $proposal->refresh();
    $client = Client::sole();
    expect($proposal->status)->toBe(ProposalStatus::Accepted)
        ->and($proposal->accepted_by)->toBe('Ada Obi')
        ->and($proposal->client_id)->toBe($client->id)
        ->and($client->name)->toBe('Grand Hotel')
        ->and($this->prospect->fresh()->stage)->toBe(ProspectStage::Won)
        ->and(CrmActivity::where('type', ActivityType::ProposalAccepted)->count())->toBe(1);

    Notification::assertSentTo($this->owner, ProposalAnsweredNotification::class);

    $this->post(route('proposals.public.decline', $proposal->token))->assertSessionHasErrors('name');
    $this->actingAs($this->owner)->put(route('proposals.update', $proposal), [
        'title' => 'Changed', 'currency' => 'USD', 'content' => [], 'items' => [['name' => 'Tour', 'price_cents' => 1]],
    ])->assertSessionHasErrors('title');
    expect($proposal->fresh()->status)->toBe(ProposalStatus::Accepted);
});

test('declining records the reason, and expired proposals cannot be answered', function () {
    Notification::fake();
    $proposal = sentProposal();

    $this->post(route('proposals.public.decline', $proposal->token), ['reason' => 'Over budget'])->assertSessionHasNoErrors();

    expect($proposal->fresh()->status)->toBe(ProposalStatus::Declined)
        ->and($proposal->fresh()->decline_reason)->toBe('Over budget')
        ->and(Client::count())->toBe(0);
    Notification::assertSentTo($this->owner, ProposalAnsweredNotification::class);

    $expired = sentProposal(['valid_until' => now()->subDay()->toDateString()]);
    expect($expired->currentStatus())->toBe(ProposalStatus::Expired);

    $this->post(route('proposals.public.accept', $expired->token), ['name' => 'Ada', 'agree' => '1'])->assertSessionHasErrors('name');
    expect($expired->fresh()->status)->toBe(ProposalStatus::Sent);
});

test('viewers cannot create proposals, and other workspaces\' proposals are off limits', function () {
    $viewer = User::factory()->create();
    $this->workspace->addMember($viewer, WorkspaceRole::Viewer);
    $viewer->switchWorkspace($this->workspace);

    $this->actingAs($viewer)->post(route('proposals.store'), ['prospect' => $this->prospect->ulid])->assertForbidden();
    $this->actingAs($viewer)->get(route('proposals.index'))->assertOk();

    $theirs = Proposal::factory()->create();
    $this->actingAs($this->owner)->get(route('proposals.edit', $theirs))->assertNotFound();
    $this->actingAs($this->owner)->post(route('proposals.store'), ['prospect' => Prospect::factory()->create()->ulid])->assertNotFound();
});

test('the agency and the business can download the proposal as a PDF', function () {
    $proposal = sentProposal(['title' => 'Tour for Grand Hotel']);

    $response = $this->actingAs($this->owner)->get(route('proposals.pdf', $proposal))->assertOk()
        ->assertHeader('Content-Type', 'application/pdf')
        ->assertHeader('Content-Disposition', 'attachment; filename="tour-for-grand-hotel.pdf"');
    expect($response->getContent())->toStartWith('%PDF');

    auth()->logout();
    expect($this->get(route('proposals.public.pdf', $proposal->token))->assertOk()->getContent())->toStartWith('%PDF')
        ->and($proposal->fresh()->view_count)->toBe(0);

    $draft = Proposal::factory()->forProspect($this->prospect)->create();
    $this->get(route('proposals.public.pdf', $draft->token))->assertNotFound();
    $this->actingAs($this->owner)->get(route('proposals.pdf', Proposal::factory()->create()))->assertNotFound();
});

test('a mail setup problem is not blamed on the address', function (string $reason, string $expected) {
    expect(MailFailure::message(new RuntimeException($reason)))->toContain($expected);
})->with([
    ['The example.com domain is not verified.', 'not set up correctly'],
    ['API key is invalid', 'not set up correctly'],
    ['Invalid recipient address', 'check the address'],
]);
