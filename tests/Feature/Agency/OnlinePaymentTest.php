<?php

use App\Enums\InvoiceStatus;
use App\Enums\PaymentProvider;
use App\Enums\WorkspaceRole;
use App\Mail\ClientMail;
use App\Models\Client;
use App\Models\Invoice;
use App\Models\InvoicePayment;
use App\Models\PaymentAccount;
use App\Models\User;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    Mail::fake();
    Http::preventStrayRequests();
    // With the dev server running, pages would otherwise be rendered through it.
    config(['inertia.ssr.enabled' => false]);
    $this->owner = User::factory()->withWorkspace()->create();
    $this->workspace = $this->owner->currentWorkspace;
    $this->client = Client::factory()->create(['workspace_id' => $this->workspace->id, 'email' => 'ada@grand.test']);
    $this->invoice = Invoice::factory()->create(['client_id' => $this->client->id, 'total_cents' => 25000, 'currency' => 'USD']);
});

function stripeAccount(): PaymentAccount
{
    return PaymentAccount::factory()->create(['workspace_id' => test()->workspace->id]);
}

/** Stripe's answers for one checkout, paid or not. */
function fakeStripe(string $paymentStatus = 'paid', int $amount = 25000): void
{
    Http::fake([
        'api.stripe.com/v1/checkout/sessions' => Http::response(['id' => 'cs_1', 'url' => 'https://checkout.stripe.com/pay/cs_1']),
        'api.stripe.com/v1/checkout/sessions/cs_1' => Http::response(['payment_status' => $paymentStatus, 'status' => 'open', 'amount_total' => $amount, 'currency' => 'usd']),
    ]);
}

/** The client presses Pay, then comes back from the provider. */
function payAndReturn(): void
{
    $invoice = test()->invoice;
    test()->post(route('invoices.public.pay', [$invoice->token, 'stripe']))->assertRedirect('https://checkout.stripe.com/pay/cs_1');
    test()->get(route('invoices.public.return', [$invoice->token, InvoicePayment::latest('id')->first()->reference]))->assertRedirect();
}

test('only working keys are saved, encrypted, and never sent back', function () {
    Http::fakeSequence('api.stripe.com/*')->push([], 401)->push(['data' => []]);
    $url = route('payment-accounts.store', 'stripe');

    $this->actingAs($this->owner)->put($url, ['secret_key' => 'sk_test_wrong'])->assertSessionHasErrors('secret_key');
    expect(PaymentAccount::count())->toBe(0);

    $this->put($url, ['secret_key' => 'sk_test_abc123XYZ9'])->assertSessionHasNoErrors();

    expect(PaymentAccount::sole()->isTestMode())->toBeTrue()
        ->and(DB::table('payment_accounts')->value('credentials'))->not->toContain('abc123');

    $this->get(route('invoices.index'))->assertDontSee('sk_test_abc123XYZ9')
        ->assertInertia(fn (Assert $page) => $page->where('providers.0.connected', true)->where('providers.0.hint', '••••XYZ9'));
});

test('a client pays by card: the invoice settles itself and both sides are told', function () {
    stripeAccount();
    fakeStripe();

    $this->get(route('invoices.public', $this->invoice->token))
        ->assertInertia(fn (Assert $page) => $page->has('online', 1)->where('online.0.provider', 'stripe'));

    payAndReturn();

    expect($this->invoice->fresh()->status)->toBe(InvoiceStatus::Paid)
        ->and($this->invoice->fresh()->paid_method)->toBe('stripe');
    Mail::assertSent(ClientMail::class, 2);
    Http::assertSent(fn (Request $request) => $request->method() === 'POST' && $request['line_items'][0]['price_data']['unit_amount'] === 25000);
});

test('an invoice is not settled unless the provider confirms the full amount', function (string $status, int $amount) {
    stripeAccount();
    fakeStripe($status, $amount);

    payAndReturn();

    expect($this->invoice->fresh()->status)->toBe(InvoiceStatus::Open);
})->with([
    'unpaid' => ['unpaid', 25000],
    'short paid' => ['paid', 100],
]);

test('a webhook is only a nudge: the provider is asked before anything is believed', function () {
    $account = stripeAccount();
    Http::fake(['api.stripe.com/v1/checkout/sessions/cs_1' => Http::sequence()
        ->push(['payment_status' => 'unpaid', 'status' => 'open'])
        ->push(['payment_status' => 'paid', 'amount_total' => 25000, 'currency' => 'usd'])]);
    InvoicePayment::create(['invoice_id' => $this->invoice->id, 'payment_account_id' => $account->id, 'provider' => PaymentProvider::Stripe, 'reference' => 'tv-abc', 'external_id' => 'cs_1', 'amount_cents' => 25000, 'currency' => 'USD', 'status' => 'pending']);
    $claim = ['type' => 'checkout.session.completed', 'data' => ['object' => ['id' => 'cs_1', 'payment_status' => 'paid']]];

    $this->postJson(route('webhooks.payments', $account->webhook_key), $claim)->assertOk();
    expect($this->invoice->fresh()->status)->toBe(InvoiceStatus::Open);

    $this->postJson(route('webhooks.payments', $account->webhook_key), $claim)->assertOk();
    expect($this->invoice->fresh()->status)->toBe(InvoiceStatus::Paid);

    $this->postJson(route('webhooks.payments', 'not-a-real-key'), $claim)->assertNotFound();
});

test('a client who closed the tab is picked up by the scheduled check, and is not charged again', function () {
    stripeAccount();
    fakeStripe();
    $this->post(route('invoices.public.pay', [$this->invoice->token, 'stripe']));

    // Pressing Pay again finds the first payment went through.
    $this->post(route('invoices.public.pay', [$this->invoice->token, 'stripe']))
        ->assertRedirect(route('invoices.public', [$this->invoice->token, 'payment' => 'paid']));

    expect(InvoicePayment::count())->toBe(1)
        ->and($this->invoice->fresh()->status)->toBe(InvoiceStatus::Paid);

    $this->artisan('payments:check')->assertSuccessful();
    Mail::assertSent(ClientMail::class, 2);
});

test('money arriving for a cancelled invoice is flagged for refund, not hidden', function () {
    stripeAccount();
    fakeStripe();
    $this->post(route('invoices.public.pay', [$this->invoice->token, 'stripe']));
    $this->invoice->forceFill(['status' => InvoiceStatus::Void])->save();

    $this->artisan('payments:check')->assertSuccessful();

    expect($this->invoice->fresh()->status)->toBe(InvoiceStatus::Void)
        ->and(InvoicePayment::sole()->status)->toBe('paid');
    Mail::assertSent(ClientMail::class, fn (ClientMail $mail) => str_contains($mail->emailSubject, 'refund'));
});

test('PayPal money is captured when the client comes back', function () {
    PaymentAccount::factory()->create(['workspace_id' => $this->workspace->id, 'provider' => PaymentProvider::PayPal, 'credentials' => ['client_id' => 'id', 'client_secret' => 'secret', 'mode' => 'sandbox']]);
    Http::fake([
        '*/v1/oauth2/token' => Http::response(['access_token' => 'token']),
        '*/v2/checkout/orders' => Http::response(['id' => 'O-1', 'links' => [['rel' => 'approve', 'href' => 'https://www.sandbox.paypal.com/checkoutnow?token=O-1']]]),
        '*/v2/checkout/orders/O-1' => Http::response(['status' => 'APPROVED']),
        '*/v2/checkout/orders/O-1/capture' => Http::response(['status' => 'COMPLETED', 'purchase_units' => [['payments' => ['captures' => [['status' => 'COMPLETED', 'amount' => ['value' => '250.00', 'currency_code' => 'USD']]]]]]]),
    ]);

    $this->post(route('invoices.public.pay', [$this->invoice->token, 'paypal']));
    $this->get(route('invoices.public.return', [$this->invoice->token, InvoicePayment::sole()->reference]));

    expect($this->invoice->fresh()->status)->toBe(InvoiceStatus::Paid)
        ->and($this->invoice->fresh()->paid_method)->toBe('paypal');
});

test('a provider that cannot charge the currency is not offered', function () {
    PaymentAccount::factory()->create(['workspace_id' => $this->workspace->id, 'provider' => PaymentProvider::PayPal]);
    $this->invoice->forceFill(['currency' => 'INR'])->save();

    $this->get(route('invoices.public', $this->invoice->token))->assertInertia(fn (Assert $page) => $page->has('online', 0));
    $this->post(route('invoices.public.pay', [$this->invoice->token, 'paypal']))->assertNotFound();
});

test('editors and strangers cannot touch a payment account', function () {
    $account = stripeAccount();
    $editor = User::factory()->create();
    $this->workspace->addMember($editor, WorkspaceRole::Editor);
    $editor->switchWorkspace($this->workspace);

    $this->actingAs($editor)->delete(route('payment-accounts.destroy', 'stripe'))->assertForbidden();
    $this->actingAs(User::factory()->withWorkspace()->create())->delete(route('payment-accounts.destroy', 'stripe'))->assertNotFound();

    expect($account->fresh())->not->toBeNull();
});
