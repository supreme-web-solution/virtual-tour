<?php

use App\Enums\HostingStatus;
use App\Enums\InvoiceStatus;
use App\Enums\ProjectStatus;
use App\Mail\ClientMail;
use App\Models\Client;
use App\Models\HostingSubscription;
use App\Models\Invoice;
use App\Models\Project;
use App\Models\User;
use App\Models\VirtualTour;
use App\Services\Agency\Billing;
use Illuminate\Support\Facades\Mail;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    Mail::fake();
    $this->owner = User::factory()->withWorkspace()->create();
    $this->workspace = $this->owner->currentWorkspace;
    $this->client = Client::factory()->create(['workspace_id' => $this->workspace->id, 'email' => 'ada@grand.test']);
});

function hostingFor(array $attributes = []): HostingSubscription
{
    return HostingSubscription::factory()->create(['client_id' => test()->client->id, ...$attributes]);
}

test('an agency invoices a client, emails it and marks it paid, which starts the waiting project', function () {
    $project = Project::factory()->create(['client_id' => $this->client->id]);
    $project->forceFill(['status' => ProjectStatus::AwaitingPayment])->save();

    $this->actingAs($this->owner)->post(route('invoices.store'), [
        'client' => $this->client->ulid,
        'project' => $project->ulid,
        'items' => [['description' => 'Virtual tour', 'quantity' => 2, 'amount' => '150.50']],
        'due_on' => today()->addWeek()->toDateString(),
        'send' => true,
    ])->assertSessionHasNoErrors();

    $invoice = Invoice::sole();
    expect($invoice->number)->toBe('INV-0001')
        ->and($invoice->total_cents)->toBe(30100)
        ->and($invoice->sent_at)->not->toBeNull();
    Mail::assertSent(ClientMail::class, 1);

    $this->post(route('invoices.paid', $invoice), ['method' => 'bank_transfer', 'paid_on' => today()->toDateString()])
        ->assertSessionHasNoErrors();

    expect($invoice->fresh()->status)->toBe(InvoiceStatus::Paid)
        ->and($project->fresh()->status)->toBe(ProjectStatus::AwaitingAssets);
});

test('another workspace cannot see or change an invoice, and cannot bill your client', function () {
    $invoice = Invoice::factory()->create(['client_id' => $this->client->id]);
    $stranger = User::factory()->withWorkspace()->create();

    $this->actingAs($stranger)->get(route('invoices.index'))
        ->assertInertia(fn (Assert $page) => $page->has('invoices', 0));
    $this->post(route('invoices.paid', $invoice), ['method' => 'cash', 'paid_on' => today()->toDateString()])->assertNotFound();
    $this->post(route('invoices.store'), [
        'client' => $this->client->ulid,
        'items' => [['description' => 'x', 'quantity' => 1, 'amount' => 5]],
        'due_on' => today()->toDateString(),
    ])->assertSessionHasErrors('client');
});

test('the client sees what they owe and how to pay, and can download it', function () {
    $this->workspace->forceFill(['payment_settings' => ['payment_link' => 'https://pay.example/agency', 'instructions' => 'Test Bank 123']])->save();
    $invoice = Invoice::factory()->create(['client_id' => $this->client->id]);

    $this->get(route('invoices.public', $invoice->token))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('public/Invoice')
            ->where('payment.payment_link', 'https://pay.example/agency')
            ->where('invoice.total_cents', 50000));

    expect($this->get(route('invoices.public.pdf', $invoice->token))->assertOk()->getContent())->toStartWith('%PDF');
    $this->get(route('invoices.public', str_repeat('a', 40)))->assertNotFound();
});

test('a payment link must be a secure web address', function () {
    $this->actingAs($this->owner)->put(route('invoices.settings'), [
        'payment_link' => 'javascript:alert(1)',
        'send_reminders' => true,
        'suspend_unpaid' => false,
        'grace_days' => 14,
    ])->assertSessionHasErrors('payment_link');
});

test('the daily run bills each hosting period once, a week ahead', function () {
    $hosting = hostingFor(['next_renewal_on' => today()->addDays(7)]);
    $later = hostingFor(['next_renewal_on' => today()->addDays(20)]);
    hostingFor(['next_renewal_on' => today(), 'status' => HostingStatus::Cancelled]);

    $this->artisan('billing:run')->assertSuccessful();
    $this->artisan('billing:run')->assertSuccessful();

    $invoice = Invoice::sole();
    expect($invoice->hosting_subscription_id)->toBe($hosting->id)
        ->and($invoice->due_on->toDateString())->toBe(today()->addDays(7)->toDateString())
        ->and($hosting->fresh()->next_renewal_on->toDateString())->toBe(today()->addDays(7)->addMonthNoOverflow()->toDateString())
        ->and($later->invoices()->count())->toBe(0);
});

test('unpaid hosting is reminded, pauses the tour after the grace period and comes back once paid', function () {
    $this->workspace->forceFill(['payment_settings' => ['suspend_unpaid' => true, 'grace_days' => 10]])->save();
    $tour = VirtualTour::factory()->inWorkspace($this->workspace)->published()->create();
    $hosting = hostingFor(['virtual_tour_id' => null]);
    $hosting->forceFill(['virtual_tour_id' => $tour->id])->save();

    $billing = app(Billing::class);
    $invoice = $billing->invoice($this->client, [['description' => 'Hosting', 'quantity' => 1, 'unit_cents' => 2500]], today(), hosting: $hosting, periodStart: today());
    $billing->send($invoice);

    $this->travel(2)->days();
    expect($billing->run())->toMatchArray(['reminded' => 1, 'suspended' => 0]);

    $this->travel(10)->days();
    expect($billing->run())->toMatchArray(['reminded' => 1, 'suspended' => 1]);
    $this->get(route('tours.public', $tour->public_id))
        ->assertInertia(fn (Assert $page) => $page->component('public/TourUnavailable'));

    $billing->markPaid($invoice->fresh(), 'cash', now());

    expect($hosting->fresh()->status)->toBe(HostingStatus::Active);
    $this->get(route('tours.public', $tour->public_id))
        ->assertInertia(fn (Assert $page) => $page->component('public/TourViewer'));
});

test('tours stay online when unpaid unless the agency switched pausing on', function () {
    $hosting = hostingFor();
    app(Billing::class)->invoice($this->client, [['description' => 'Hosting', 'quantity' => 1, 'unit_cents' => 2500]], today()->subDays(60), hosting: $hosting, periodStart: today()->subDays(60));

    expect(app(Billing::class)->suspendUnpaid())->toBe(0)
        ->and($hosting->fresh()->status)->toBe(HostingStatus::Active);
});
