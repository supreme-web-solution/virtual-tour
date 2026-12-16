<?php

use App\Enums\ActivityType;
use App\Enums\WorkspaceRole;
use App\Jobs\PlaceVoiceCallJob;
use App\Models\CreditWallet;
use App\Models\Prospect;
use App\Models\User;
use App\Models\VoiceAgent;
use App\Models\VoiceCallSession;
use App\Models\VoiceCampaign;
use App\Models\VoiceCampaignContact;
use App\Models\VoiceContact;
use App\Models\VoicePhoneNumber;
use App\Models\VoiceSuppression;
use App\Services\Credits\CreditService;
use App\Services\Voice\Providers\RetellVoiceProvider;
use App\Services\Voice\VoiceAgentTemplates;
use App\Services\Voice\VoiceCallScheduler;
use App\Services\Voice\VoiceComplianceGate;
use App\Services\Voice\VoiceOutcomeService;
use App\Services\Voice\VoiceProviderInterface;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    config([
        'ai_calling.enabled' => true,
        'ai_calling.kill_switch' => false,
        'ai_calling.billing.unlimited' => false,
        'ai_calling.retell.api_key' => 'retell-test',
        'ai_calling.zernio.api_key' => null,
    ]);

    $this->owner = User::factory()->withWorkspace()->create();
    $this->workspace = $this->owner->currentWorkspace;
    app(CreditService::class)->grant($this->workspace->id, 500, 'Test');
});

function callableProspect(object $test, array $attributes = []): Prospect
{
    return Prospect::factory()->create($attributes + [
        'workspace_id' => $test->workspace->id,
        'phone' => '(254) 883-6000',
        'email' => null,
    ]);
}

function publishedCampaign(object $test): VoiceCampaign
{
    $agent = VoiceAgent::factory()->published()->create(['workspace_id' => $test->workspace->id]);
    $number = VoicePhoneNumber::factory()->create(['workspace_id' => $test->workspace->id, 'status' => 'active']);

    return VoiceCampaign::factory()->create([
        'workspace_id' => $test->workspace->id,
        'agent_id' => $agent->id,
        'phone_number_id' => $number->id,
        'status' => 'running',
        'timezone' => 'UTC',
        'calling_hours_start' => '00:00',
        'calling_hours_end' => '23:59',
        'calling_days' => [1, 2, 3, 4, 5, 6, 7],
    ]);
}

test('a prospect phone number is stored in international form', function () {
    $prospect = callableProspect($this);

    expect($prospect->phone_e164)->toBe('+12548836000');

    $prospect->update(['phone' => 'call me']);

    expect($prospect->fresh()->phone_e164)->toBeNull();
});

test('every calling page opens for the workspace', function (string $path, string $component) {
    $this->actingAs($this->owner)->get('/ai-calling'.$path)
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component($component));
})->with([
    ['', 'ai-calling/Index'],
    ['/agents', 'ai-calling/Agents'],
    ['/campaigns', 'ai-calling/Campaigns'],
    ['/history', 'ai-calling/History'],
    ['/activity', 'ai-calling/Activity'],
]);

test('calling can be switched off for everyone or one workspace', function () {
    config(['ai_calling.enabled' => false]);
    $this->actingAs($this->owner)->get('/ai-calling')->assertNotFound();

    config(['ai_calling.enabled' => true]);
    $this->workspace->forceFill(['ai_calling_disabled' => true])->save();
    $this->actingAs($this->owner)->get('/ai-calling')->assertNotFound();
});

test('a viewer can look but not change anything', function () {
    $viewer = User::factory()->create();
    $this->workspace->addMember($viewer, WorkspaceRole::Viewer);
    $viewer->switchWorkspace($this->workspace);

    $this->actingAs($viewer)->get('/ai-calling')->assertOk();
    $this->actingAs($viewer)->post('/ai-calling/kill-switch')->assertForbidden();
});

test('publishing an agent creates the voice agent and a version', function () {
    Http::fake([
        'api.retellai.com/create-retell-llm' => Http::response(['llm_id' => 'llm_1']),
        'api.retellai.com/create-agent' => Http::response(['agent_id' => 'agent_1']),
    ]);
    $agent = VoiceAgent::factory()->create(['workspace_id' => $this->workspace->id]);

    $this->actingAs($this->owner)->post("/ai-calling/agents/{$agent->id}/publish")->assertRedirect();

    $agent->refresh();
    expect($agent->status)->toBe('published')
        ->and($agent->provider_agent_id)->toBe('agent_1')
        ->and($agent->version)->toBe(1);
});

test('a call is only placed once the contact passes the compliance checks', function () {
    $campaign = publishedCampaign($this);
    $prospect = callableProspect($this);
    $contact = VoiceContact::factory()->create(['workspace_id' => $this->workspace->id, 'prospect_id' => $prospect->id, 'phone_e164' => $prospect->phone_e164]);
    $cc = VoiceCampaignContact::query()->create(['campaign_id' => $campaign->id, 'contact_id' => $contact->id]);
    $gate = app(VoiceComplianceGate::class);

    expect($gate->check($campaign, $cc, $contact))->toBeNull();

    $contact->update(['do_not_call' => true]);
    expect($gate->check($campaign, $cc, $contact)['reason'])->toBe('do_not_call');

    $contact->update(['do_not_call' => false]);
    VoiceSuppression::query()->create(['workspace_id' => $this->workspace->id, 'phone_e164' => $contact->phone_e164]);
    expect($gate->check($campaign, $cc, $contact)['reason'])->toBe('suppressed');
});

test('calls wait when the workspace has no credits left', function () {
    $campaign = publishedCampaign($this);
    $contact = VoiceContact::factory()->create(['workspace_id' => $this->workspace->id, 'phone_e164' => '+12548836000']);
    $cc = VoiceCampaignContact::query()->create(['campaign_id' => $campaign->id, 'contact_id' => $contact->id]);
    CreditWallet::query()->where('workspace_id', $this->workspace->id)->update(['balance' => 0]);

    expect(app(VoiceComplianceGate::class)->check($campaign, $cc, $contact)['reason'])->toBe('insufficient_credits');
});

test('the scheduler queues a due call for a running campaign', function () {
    Queue::fake();
    $campaign = publishedCampaign($this);
    $prospect = callableProspect($this);
    $contact = VoiceContact::factory()->create(['workspace_id' => $this->workspace->id, 'prospect_id' => $prospect->id, 'phone_e164' => $prospect->phone_e164]);
    VoiceCampaignContact::query()->create(['campaign_id' => $campaign->id, 'contact_id' => $contact->id]);

    $stats = app(VoiceCallScheduler::class)->dispatchDue();

    expect($stats['queued'])->toBe(1);
    Queue::assertPushed(PlaceVoiceCallJob::class);
    expect(VoiceCallSession::query()->where('workspace_id', $this->workspace->id)->count())->toBe(1);
});

test('the job dials through the voice provider with details about the prospect', function () {
    $campaign = publishedCampaign($this);
    $prospect = callableProspect($this, ['name' => 'Quality Inn', 'city' => 'Marlin']);
    $contact = VoiceContact::factory()->create(['workspace_id' => $this->workspace->id, 'prospect_id' => $prospect->id, 'phone_e164' => $prospect->phone_e164]);
    $cc = VoiceCampaignContact::query()->create(['campaign_id' => $campaign->id, 'contact_id' => $contact->id, 'status' => 'queued']);
    $session = VoiceCallSession::query()->create([
        'workspace_id' => $this->workspace->id, 'campaign_id' => $campaign->id, 'campaign_contact_id' => $cc->id,
        'contact_id' => $contact->id, 'agent_id' => $campaign->agent_id, 'idempotency_key' => 'k-1',
        'from_number' => '+15550001111', 'to_number' => $contact->phone_e164, 'status' => 'queued',
    ]);

    $this->app->bind(VoiceProviderInterface::class, fn () => new class extends RetellVoiceProvider
    {
        /** @var array<string, mixed> */
        public static array $dialed = [];

        public function startCall(string $agentId, string $from, string $to, string $idempotencyKey, array $variables = [], array $metadata = [], ?int $maxCallSeconds = null): array
        {
            self::$dialed = compact('agentId', 'to', 'variables');

            return ['call_id' => 'call_1'];
        }
    });

    (new PlaceVoiceCallJob($session->id))->handle(app(VoiceProviderInterface::class), app(VoiceComplianceGate::class));

    $dialed = get_class(app(VoiceProviderInterface::class))::$dialed;

    expect($dialed['to'])->toBe('+12548836000')
        ->and($dialed['variables']['contact_company'])->toBe('Quality Inn')
        ->and($dialed['variables']['business_city'])->toBe('Marlin')
        ->and($session->fresh()->provider_call_id)->toBe('call_1');
});

test('a finished call is charged in credits and logged on the prospect', function () {
    $prospect = callableProspect($this, ['name' => 'Quality Inn']);
    $contact = VoiceContact::factory()->create(['workspace_id' => $this->workspace->id, 'prospect_id' => $prospect->id, 'phone_e164' => $prospect->phone_e164]);
    $session = VoiceCallSession::query()->create([
        'workspace_id' => $this->workspace->id, 'contact_id' => $contact->id, 'idempotency_key' => 'k-2',
        'provider_call_id' => 'call_2', 'from_number' => '+15550001111', 'to_number' => $contact->phone_e164,
        'status' => 'dialing', 'started_by_user_id' => $this->owner->id,
    ]);
    $before = CreditWallet::query()->where('workspace_id', $this->workspace->id)->value('balance');

    app(VoiceOutcomeService::class)->handle(['event' => 'call_ended', 'call_id' => 'call_2', 'call' => [
        'call_id' => 'call_2', 'disconnection_reason' => 'agent_hangup', 'duration_ms' => 90000,
        'transcript' => 'Agent: Hi', 'call_cost' => ['combined_cost' => 40], 'start_timestamp' => 1, 'end_timestamp' => 90001,
    ]]);
    app(VoiceOutcomeService::class)->handle(['event' => 'call_analyzed', 'call_id' => 'call_2', 'call' => [
        'call_id' => 'call_2', 'call_analysis' => [
            'call_summary' => 'They want a tour.',
            'custom_analysis_data' => ['interested' => true, 'email_address' => 'owner@qualityinn.example', 'interest_score' => 80, 'next_action' => 'Send a proposal'],
        ],
    ]]);

    $session->refresh();
    $after = CreditWallet::query()->where('workspace_id', $this->workspace->id)->value('balance');

    expect($session->status)->toBe('ended')
        ->and($session->credits_charged)->not->toBeNull()
        ->and($after)->toBeLessThan($before)
        ->and($prospect->fresh()->email)->toBe('owner@qualityinn.example');

    $activity = $prospect->activities()->where('type', ActivityType::Call->value)->first();
    expect($activity)->not->toBeNull()
        ->and($activity->body)->toContain('They want a tour');

    // Delivered twice, charged once.
    app(VoiceOutcomeService::class)->handle(['event' => 'call_ended', 'call_id' => 'call_2', 'call' => ['call_id' => 'call_2', 'duration_ms' => 90000, 'call_cost' => ['combined_cost' => 40]]]);
    expect(CreditWallet::query()->where('workspace_id', $this->workspace->id)->value('balance'))->toBe($after);
});

test('someone who asks not to be called is never rung again', function () {
    $prospect = callableProspect($this);
    $campaign = publishedCampaign($this);
    $contact = VoiceContact::factory()->create(['workspace_id' => $this->workspace->id, 'prospect_id' => $prospect->id, 'phone_e164' => $prospect->phone_e164]);
    $cc = VoiceCampaignContact::query()->create(['campaign_id' => $campaign->id, 'contact_id' => $contact->id, 'status' => 'queued']);
    VoiceCallSession::query()->create([
        'workspace_id' => $this->workspace->id, 'campaign_id' => $campaign->id, 'campaign_contact_id' => $cc->id, 'contact_id' => $contact->id, 'idempotency_key' => 'k-3',
        'provider_call_id' => 'call_3', 'from_number' => '+15550001111', 'to_number' => $contact->phone_e164, 'status' => 'dialing',
    ]);

    app(VoiceOutcomeService::class)->handle(['event' => 'call_ended', 'call_id' => 'call_3', 'call' => ['call_id' => 'call_3', 'duration_ms' => 20000, 'disconnection_reason' => 'user_hangup']]);
    app(VoiceOutcomeService::class)->handle(['event' => 'call_analyzed', 'call_id' => 'call_3', 'call' => ['call_id' => 'call_3', 'call_analysis' => ['custom_analysis_data' => ['opted_out' => true]]]]);

    expect(VoiceSuppression::query()->where('phone_e164', $contact->phone_e164)->exists())->toBeTrue()
        ->and($contact->fresh()->do_not_call)->toBeTrue();
});

test('the webhook refuses a message that is not signed', function () {
    $this->postJson('/webhooks/retell', ['event' => 'call_ended', 'call' => ['call_id' => 'x']])->assertUnauthorized();
});

test('the webhook accepts a signed message once', function () {
    $body = json_encode(['event' => 'call_started', 'call' => ['call_id' => 'unknown_call']]);
    $stamp = (string) (int) (microtime(true) * 1000);
    $signature = 'v='.$stamp.',d='.hash_hmac('sha256', $body.$stamp, 'retell-test');

    $this->call('POST', '/webhooks/retell', [], [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_X_RETELL_SIGNATURE' => $signature], $body)->assertOk();
    $this->call('POST', '/webhooks/retell', [], [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_X_RETELL_SIGNATURE' => $signature], $body)->assertOk()->assertJson(['duplicate' => true]);
});

test('admins can open and change the calling settings, others cannot', function () {
    $admin = User::factory()->create(['is_admin' => true]);

    $this->actingAs($this->owner)->get('/admin/ai-calling')->assertForbidden();

    $this->actingAs($admin)->withSession(['auth.password_confirmed_at' => time()])
        ->get('/admin/ai-calling')->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('admin/AiCallingSettings'));

    $this->actingAs($admin)->put("/admin/ai-calling/workspaces/{$this->workspace->ulid}", ['enabled' => false, 'unlimited' => 'default'])->assertRedirect();

    expect($this->workspace->fresh()->ai_calling_disabled)->toBeTrue();
});

test('the call agent is told it is an AI and to stop when asked', function () {
    $agent = VoiceAgent::factory()->create(['workspace_id' => $this->workspace->id]);
    $prompt = VoiceAgentTemplates::buildPrompt($agent);

    expect($prompt)->toContain('AI assistant')
        ->and($prompt)->toContain('end_call');
});

test('opening campaigns from a prospect page pre-selects that prospect', function () {
    $mine = callableProspect($this);
    $other = Prospect::factory()->create(['phone' => '(254) 883-6000']);

    $this->actingAs($this->owner)->get('/ai-calling/campaigns?prospects='.$mine->ulid.','.$other->ulid)
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->has('preselected', 1)->where('preselected.0.id', $mine->id));
});

test('the numbers window loads on demand and cannot share numbers until one is ready', function () {
    $admin = User::factory()->create(['is_admin' => true]);

    $this->actingAs($admin)->get('/admin/ai-calling')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->missing('numbersPanel')->where('sharedActive', 0));

    $this->actingAs($admin)->get('/admin/ai-calling', ['X-Inertia-Partial-Component' => 'admin/AiCallingSettings', 'X-Inertia-Partial-Data' => 'numbersPanel'])
        ->assertOk();

    $this->actingAs($admin)->put('/admin/ai-calling/numbers/shared', ['on' => true]);
    expect(config('ai_calling.numbers.shared_mode'))->toBeFalsy();
});

test('when the platform supplies numbers the workspace just sees them', function () {
    config(['ai_calling.numbers.shared_mode' => true]);
    VoicePhoneNumber::factory()->create(['workspace_id' => null, 'shared' => true, 'status' => 'active', 'e164' => '+15550002222']);

    $this->actingAs($this->owner)->get('/ai-calling')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('setup.numbers_provided', true)
            ->where('setup.numbers', 1)
            ->where('numbers.0.e164', '+15550002222'));
});
