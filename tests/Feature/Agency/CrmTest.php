<?php

use App\Contracts\AI\StructuredOutputProvider;
use App\Enums\ActivityType;
use App\Enums\GenerationStatus;
use App\Enums\ProspectStage;
use App\Enums\WorkspaceRole;
use App\Exceptions\ProviderException;
use App\Http\Controllers\OutreachController;
use App\Mail\OutreachMail;
use App\Models\AiGeneration;
use App\Models\Client;
use App\Models\CrmActivity;
use App\Models\OutreachSuppression;
use App\Models\Prospect;
use App\Models\ServicePackage;
use App\Models\User;
use App\Services\Credits\CreditService;
use Illuminate\Support\Facades\Mail;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Fakes\FakeStructuredOutputProvider;

beforeEach(function () {
    $this->owner = User::factory()->withWorkspace()->create(['email' => 'owner@agency.test']);
    $this->workspace = $this->owner->currentWorkspace;
    $this->workspace->forceFill(['name' => 'Elite Tours', 'agency_profile' => ['currency' => 'USD', 'markets' => ['hotels']]])->save();
    $this->editor = User::factory()->create(['email' => 'rep@agency.test']);
    $this->workspace->addMember($this->editor, WorkspaceRole::Editor);
    $this->editor->switchWorkspace($this->workspace);
    $this->prospect = Prospect::factory()->create([
        'workspace_id' => $this->workspace->id,
        'name' => 'Grand Hotel',
        'contact_name' => 'Ada',
        'email' => 'ada@grand.test',
        'phone' => '+234 801 234 5678',
    ]);
});

function draftFrom(FakeStructuredOutputProvider $ai): void
{
    app()->instance(StructuredOutputProvider::class, $ai);
}

test('the pipeline board groups prospects by stage with counts and deal values', function () {
    Prospect::factory()->create(['workspace_id' => $this->workspace->id, 'stage' => ProspectStage::Qualified, 'deal_value_cents' => 50000, 'assigned_to' => $this->editor->id]);
    Prospect::factory()->create(['workspace_id' => $this->workspace->id, 'stage' => ProspectStage::Qualified, 'deal_value_cents' => 25000]);
    Prospect::factory()->create(['stage' => ProspectStage::Qualified]);

    $this->actingAs($this->editor)->get(route('pipeline.index'))
        ->assertInertia(fn (Assert $page) => $page->component('prospects/Pipeline')
            ->has('columns', 8)
            ->where('columns.0.stage', 'new')
            ->where('columns.0.total', 1)
            ->where('columns.3.total', 2)
            ->where('columns.3.value_cents', 75000));

    $this->actingAs($this->editor)->get(route('pipeline.index', ['assigned' => 'me']))
        ->assertInertia(fn (Assert $page) => $page->where('columns.0.total', 0)->where('columns.3.total', 1));
});

test('moving a prospect between stages records the change on its timeline', function () {
    $this->actingAs($this->editor)->patch(route('prospects.stage', $this->prospect), ['stage' => 'qualified'])->assertRedirect();
    $this->actingAs($this->editor)->patch(route('prospects.stage', $this->prospect), ['stage' => 'qualified']);

    $change = CrmActivity::sole();
    expect($this->prospect->fresh()->stage)->toBe(ProspectStage::Qualified)
        ->and($change->type)->toBe(ActivityType::StageChange)
        ->and($change->meta)->toMatchArray(['from' => 'new', 'to' => 'qualified'])
        ->and($change->user_id)->toBe($this->editor->id);

    $this->actingAs($this->owner)->patch(route('prospects.stage', Prospect::factory()->create()), ['stage' => 'won'])->assertNotFound();
});

test('viewers can see the board and timeline but not change them', function () {
    $viewer = User::factory()->create();
    $this->workspace->addMember($viewer, WorkspaceRole::Viewer);
    $viewer->switchWorkspace($this->workspace);

    $this->actingAs($viewer)->get(route('pipeline.index'))->assertOk();
    $this->actingAs($viewer)->get(route('prospects.show', $this->prospect))->assertOk();
    $this->actingAs($viewer)->patch(route('prospects.stage', $this->prospect), ['stage' => 'won'])->assertForbidden();
    $this->actingAs($viewer)->post(route('prospects.activities.store', $this->prospect), ['type' => 'note', 'body' => 'Hi'])->assertForbidden();
});

test('logging a call on a new prospect marks it contacted', function () {
    $this->actingAs($this->editor)->post(route('prospects.activities.store', $this->prospect), [
        'type' => 'call',
        'body' => 'Spoke to Ada, call back Monday.',
    ])->assertSessionHasNoErrors();

    $prospect = $this->prospect->fresh();
    expect($prospect->stage)->toBe(ProspectStage::Contacted)
        ->and($prospect->last_contacted_at)->not->toBeNull()
        ->and($prospect->activities()->pluck('type')->map->value->sort()->values()->all())->toBe(['call', 'stage_change']);

    $this->actingAs($this->editor)->get(route('prospects.show', $this->prospect))
        ->assertInertia(fn (Assert $page) => $page->component('prospects/Show')
            ->has('activities', 2)
            ->where('prospect.stage', 'contacted'));
});

test('timeline entries need the right details', function () {
    $this->actingAs($this->editor)->post(route('prospects.activities.store', $this->prospect), ['type' => 'note', 'body' => ''])
        ->assertSessionHasErrors('body');
    $this->actingAs($this->editor)->post(route('prospects.activities.store', $this->prospect), ['type' => 'message', 'body' => 'Hi'])
        ->assertSessionHasErrors('channel');
    $this->actingAs($this->editor)->post(route('prospects.activities.store', $this->prospect), ['type' => 'stage_change'])
        ->assertSessionHasErrors('type');

    expect(CrmActivity::count())->toBe(0);
});

test('people delete their own notes, managers delete any, and system entries stay', function () {
    $this->actingAs($this->owner)->post(route('prospects.activities.store', $this->prospect), ['type' => 'note', 'body' => 'Owner note']);
    $this->actingAs($this->owner)->patch(route('prospects.stage', $this->prospect), ['stage' => 'won']);
    $note = CrmActivity::where('type', 'note')->sole();
    $stageChange = CrmActivity::where('type', 'stage_change')->sole();

    $this->actingAs($this->editor)->delete(route('activities.destroy', $note))->assertForbidden();
    $this->actingAs($this->owner)->delete(route('activities.destroy', $stageChange))->assertForbidden();
    $this->actingAs($this->owner)->delete(route('activities.destroy', $note))->assertRedirect();

    expect(CrmActivity::pluck('type')->map->value->all())->toBe(['stage_change']);
});

test('a client timeline includes its history as a prospect', function () {
    $this->actingAs($this->editor)->post(route('prospects.activities.store', $this->prospect), ['type' => 'call', 'body' => 'First call']);
    $this->actingAs($this->editor)->post(route('prospects.convert', $this->prospect));
    $client = Client::sole();
    $this->actingAs($this->editor)->post(route('clients.activities.store', $client), ['type' => 'meeting', 'body' => 'Shoot planned']);

    $this->actingAs($this->editor)->get(route('clients.show', $client))
        ->assertInertia(fn (Assert $page) => $page
            ->where('activities.0.type', 'meeting')
            ->where('activities.1.type', 'converted')
            ->where('activities', fn ($activities) => collect($activities)->pluck('type')->contains('call')));
});

test('the AI writes a draft for one credit using the prospect and package', function () {
    app(CreditService::class)->grant($this->workspace->id, 5, 'Test');
    $package = ServicePackage::factory()->create(['workspace_id' => $this->workspace->id, 'name' => 'Pro tour', 'price_cents' => 90000, 'currency' => 'USD']);
    draftFrom($ai = new FakeStructuredOutputProvider(['subject' => 'A virtual tour for Grand Hotel', 'body' => "Hi Ada,\n\nLet guests walk through your rooms online."]));

    $this->actingAs($this->editor)->post(route('prospects.write', $this->prospect), [
        'kind' => 'cold_email',
        'tone' => 'friendly',
        'package' => $package->ulid,
        'extra' => 'Mention the free sample scene.',
    ])->assertSessionHasNoErrors()
        ->assertInertiaFlash('draft.subject', 'A virtual tour for Grand Hotel')
        ->assertInertiaFlash('draft.kind', 'cold_email');

    $generation = AiGeneration::sole();
    expect($generation->status)->toBe(GenerationStatus::Completed)
        ->and($generation->credits_charged)->toBe(1)
        ->and(app(CreditService::class)->available($this->workspace->id))->toBe(4)
        ->and($ai->requests[0]->prompt)->toContain('Grand Hotel')->toContain('Pro tour at 900.00 USD')->toContain('free sample scene')
        ->and($ai->requests[0]->instructions)->toContain('friendly');
});

test('a failed or impossible draft costs nothing', function () {
    app(CreditService::class)->grant($this->workspace->id, 1, 'Test');
    draftFrom(new FakeStructuredOutputProvider(new ProviderException('Rate limited')));

    $this->actingAs($this->editor)->post(route('prospects.write', $this->prospect), ['kind' => 'whatsapp', 'tone' => 'direct'])
        ->assertSessionHasErrors('kind');

    expect(AiGeneration::sole()->status)->toBe(GenerationStatus::Failed)
        ->and(app(CreditService::class)->available($this->workspace->id))->toBe(1);

    draftFrom(new FakeStructuredOutputProvider(['subject' => '', 'body' => 'Hi'], configured: false));
    $this->actingAs($this->editor)->post(route('prospects.write', $this->prospect), ['kind' => 'whatsapp', 'tone' => 'direct'])
        ->assertSessionHasErrors('kind');
});

test('writing a draft needs enough credits', function () {
    draftFrom(new FakeStructuredOutputProvider(['subject' => '', 'body' => 'Hi']));

    $this->actingAs($this->editor)->post(route('prospects.write', $this->prospect), ['kind' => 'linkedin', 'tone' => 'professional'])
        ->assertSessionHasErrors('kind');

    expect(AiGeneration::count())->toBe(0);
});

test('an email goes out under the agency name with replies to the sender and an unsubscribe link', function () {
    Mail::fake();

    $this->actingAs($this->editor)->post(route('prospects.email', $this->prospect), [
        'subject' => 'A virtual tour for Grand Hotel',
        'body' => "Hi Ada,\n\nQuick idea for your rooms.",
    ])->assertSessionHasNoErrors();

    Mail::assertSent(OutreachMail::class, function (OutreachMail $mail): bool {
        $headers = $mail->headers()->text;

        return $mail->hasTo('ada@grand.test')
            && $mail->hasReplyTo('rep@agency.test')
            && $mail->hasFrom(config('mail.from.address'), 'Elite Tours')
            && $mail->hasSubject('A virtual tour for Grand Hotel')
            && str_contains($headers['List-Unsubscribe'], '/unsubscribe/')
            && $headers['List-Unsubscribe-Post'] === 'List-Unsubscribe=One-Click'
            && str_contains($mail->render(), 'Quick idea for your rooms.')
            && str_contains($mail->render(), 'Unsubscribe');
    });

    $email = CrmActivity::where('type', 'email')->sole();
    expect($email->meta)->toBe(['to' => 'ada@grand.test'])
        ->and($this->prospect->fresh()->stage)->toBe(ProspectStage::Contacted);
});

test('emails are not sent to unsubscribed addresses, missing addresses or past the daily limit', function () {
    Mail::fake();
    $email = ['subject' => 'Hello', 'body' => 'Hi there'];

    OutreachSuppression::create(['workspace_id' => $this->workspace->id, 'email' => 'ada@grand.test', 'reason' => 'unsubscribed']);
    $this->actingAs($this->editor)->post(route('prospects.email', $this->prospect), $email)->assertSessionHasErrors('body');

    $noEmail = Prospect::factory()->create(['workspace_id' => $this->workspace->id, 'email' => null]);
    $this->actingAs($this->editor)->post(route('prospects.email', $noEmail), $email)->assertSessionHasErrors('body');

    config(['agency.outreach.daily_email_limit' => 1]);
    $other = Prospect::factory()->create(['workspace_id' => $this->workspace->id, 'email' => 'bo@hotel.test']);
    $this->actingAs($this->editor)->post(route('prospects.email', $other), $email)->assertSessionHasNoErrors();
    $this->actingAs($this->editor)->post(route('prospects.email', $other), $email)->assertSessionHasErrors('body');

    Mail::assertSentCount(1);
});

test('the unsubscribe link stops further emails from that agency only', function () {
    $url = OutreachController::unsubscribeUrl($this->workspace, 'Ada@Grand.test');

    $this->get($url)->assertInertia(fn (Assert $page) => $page->component('public/Unsubscribe')
        ->where('agency', 'Elite Tours')
        ->where('email', 'ada@grand.test')
        ->where('done', false));

    // A mail app's one-click unsubscribe posts without a page.
    $this->post($url)->assertOk();

    expect(OutreachSuppression::where('workspace_id', $this->workspace->id)->where('email', 'ada@grand.test')->exists())->toBeTrue()
        ->and(OutreachSuppression::count())->toBe(1);

    $this->get($url)->assertInertia(fn (Assert $page) => $page->where('done', true));
    $this->actingAs($this->editor)->get(route('prospects.show', $this->prospect))
        ->assertInertia(fn (Assert $page) => $page->where('prospect.unsubscribed', true));

    $this->get('/unsubscribe/not-a-real-token')->assertNotFound();

    // Encrypted tokens are base64 and may contain slashes.
    $i = 0;
    do {
        $slashed = OutreachController::unsubscribeUrl($this->workspace, "guest{$i}@hotel.test");
        $i++;
    } while (! str_contains(str($slashed)->after('/unsubscribe/')->toString(), '/') && $i < 500);

    $this->get($slashed)->assertOk();
});

test('a prospect can be deleted from its page', function () {
    $this->actingAs($this->editor)->delete(route('prospects.destroy', $this->prospect))->assertRedirect(route('prospects.index'));

    expect(Prospect::count())->toBe(0);
});
