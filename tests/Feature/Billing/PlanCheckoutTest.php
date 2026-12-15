<?php

use App\Enums\SubscriptionStatus;
use App\Enums\WorkspaceRole;
use App\Models\Plan;
use App\Models\PlanPayment;
use App\Models\User;
use App\Models\Workspace;
use App\Services\Billing\SubscriptionService;
use App\Services\Credits\CreditService;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    Http::preventStrayRequests();
    config([
        'inertia.ssr.enabled' => false,
        'ai.credits.starter_balance' => 0,
        'plans.checkout.enabled' => true,
        'services.plan_payments.stripe.secret_key' => 'sk_test_platform123',
    ]);
    $this->free = Plan::factory()->default()->with(['monthly_credits' => 10])->create(['name' => 'Free']);
    $this->pro = Plan::factory()->with(['monthly_credits' => 500])->create(['name' => 'Pro', 'price_monthly' => 4900]);
    $this->contact = Plan::factory()->create(['name' => 'Enterprise', 'price_monthly' => null]);
    $this->owner = User::factory()->withWorkspace()->create();
    $this->workspace = $this->owner->currentWorkspace;
    $this->subscriptions = app(SubscriptionService::class);
    $this->subscriptions->startDefault($this->workspace);
});

/** Stripe's answers for one checkout, paid or not. */
function fakePlanStripe(string $paymentStatus = 'paid', int $amount = 4900): void
{
    Http::fake([
        'api.stripe.com/v1/checkout/sessions' => Http::response(['id' => 'cs_plan', 'url' => 'https://checkout.stripe.com/pay/cs_plan']),
        'api.stripe.com/v1/checkout/sessions/cs_plan' => Http::response(['payment_status' => $paymentStatus, 'status' => 'open', 'amount_total' => $amount, 'currency' => 'usd']),
    ]);
}

/** The agency picks a plan, pays, and comes back. */
function payForPlan(Plan $plan): void
{
    test()->actingAs(test()->owner)->post(route('billing.checkout'), ['plan' => $plan->ulid, 'provider' => 'stripe'])
        ->assertRedirect('https://checkout.stripe.com/pay/cs_plan');
    test()->get(route('billing.return', PlanPayment::latest('id')->first()->reference))->assertRedirect(route('billing.index'));
}

test('with checkout switched off the page works as before and nothing can be bought', function () {
    config(['plans.checkout.enabled' => false]);

    $this->actingAs($this->owner)->get(route('billing.index'))
        ->assertInertia(fn (Assert $page) => $page->where('checkout.providers', [])->where('plans.1.pay_with', []));

    $this->post(route('billing.checkout'), ['plan' => $this->pro->ulid, 'provider' => 'stripe'])->assertNotFound();

    // Plans can still be assigned by hand.
    $this->subscriptions->assign($this->workspace, $this->pro, null);
    expect($this->workspace->fresh()->currentSubscription->plan->is($this->pro))->toBeTrue();
});

test('switched on without any keys it stays off', function () {
    config(['services.plan_payments.stripe.secret_key' => null]);

    $this->actingAs($this->owner)->get(route('billing.index'))
        ->assertInertia(fn (Assert $page) => $page->where('checkout.providers', []));
});

test('only paid plans with a price can be bought', function () {
    $this->actingAs($this->owner)->get(route('billing.index'))
        ->assertInertia(fn (Assert $page) => $page
            ->where('checkout.providers.0.value', 'stripe')
            ->where('plans.0.name', 'Free')->where('plans.0.pay_with', [])
            ->where('plans.1.name', 'Pro')->where('plans.1.pay_with', ['stripe'])
            ->where('plans.2.name', 'Enterprise')->where('plans.2.pay_with', []));

    $this->post(route('billing.checkout'), ['plan' => $this->free->ulid, 'provider' => 'stripe'])
        ->assertSessionHasErrors('plan');
    expect(PlanPayment::count())->toBe(0);
});

test('paying for a plan switches it on for a month and grants its credits once', function () {
    fakePlanStripe();

    payForPlan($this->pro);

    $subscription = $this->workspace->fresh()->currentSubscription;

    expect($subscription->plan->is($this->pro))->toBeTrue()
        ->and($subscription->provider)->toBe('stripe')
        ->and($subscription->auto_renew)->toBeFalse()
        ->and($subscription->current_period_end->isSameDay(now()->addMonth()))->toBeTrue()
        ->and(PlanPayment::sole()->status)->toBe('paid')
        ->and(PlanPayment::sole()->subscription_id)->toBe($subscription->id)
        ->and(app(CreditService::class)->wallet($this->workspace->id)->balance)->toBe(510);

    Http::assertSent(fn (Request $request) => $request->method() === 'POST' && $request['line_items'][0]['price_data']['unit_amount'] === 4900);

    // Going back to the page again, or the scheduled check, changes nothing.
    $this->get(route('billing.return', PlanPayment::sole()->reference));
    $this->artisan('payments:check')->assertSuccessful();

    expect(app(CreditService::class)->wallet($this->workspace->id)->balance)->toBe(510)
        ->and($this->workspace->subscriptions()->count())->toBe(2);
});

test('a plan is not switched on unless the provider confirms the full amount', function (string $status, int $amount) {
    fakePlanStripe($status, $amount);

    payForPlan($this->pro);

    expect($this->workspace->fresh()->currentSubscription->plan->is($this->free))->toBeTrue()
        ->and(PlanPayment::sole()->status)->not->toBe('paid');
})->with([
    'unpaid' => ['unpaid', 4900],
    'short paid' => ['paid', 100],
]);

test('paying again for the same plan adds a month to the end', function () {
    fakePlanStripe();
    payForPlan($this->pro);
    $first = $this->workspace->fresh()->currentSubscription->current_period_end;

    Http::fake([
        'api.stripe.com/v1/checkout/sessions' => Http::response(['id' => 'cs_plan', 'url' => 'https://checkout.stripe.com/pay/cs_plan']),
        'api.stripe.com/v1/checkout/sessions/cs_plan' => Http::response(['payment_status' => 'paid', 'amount_total' => 4900, 'currency' => 'usd']),
    ]);
    payForPlan($this->pro);

    expect($this->workspace->fresh()->currentSubscription->current_period_end->isSameDay($first->copy()->addMonthNoOverflow()))->toBeTrue();
});

test('a month that has run out ends, and the workspace goes back to the default plan', function () {
    fakePlanStripe();
    payForPlan($this->pro);
    $manual = Workspace::factory()->create();
    $this->subscriptions->assign($manual, $this->pro, null, periodEnd: now()->subDay());

    $this->travel(35)->days();
    $result = $this->subscriptions->renewDue();

    expect($result['ended'])->toBe(1)
        ->and($this->workspace->fresh()->currentSubscription->plan->is($this->free))->toBeTrue()
        ->and($this->workspace->subscriptions()->where('provider', 'stripe')->sole()->status)->toBe(SubscriptionStatus::Cancelled)
        // A plan assigned by hand keeps renewing by itself.
        ->and($manual->fresh()->currentSubscription->plan->is($this->pro))->toBeTrue();
});

test('only the workspace that paid sees the payment, and only managers can pay', function () {
    fakePlanStripe();
    payForPlan($this->pro);
    $reference = PlanPayment::sole()->reference;

    $this->actingAs(User::factory()->withWorkspace()->create())->get(route('billing.return', $reference))->assertNotFound();

    $member = User::factory()->create();
    $this->workspace->addMember($member, WorkspaceRole::Viewer);
    $member->forceFill(['current_workspace_id' => $this->workspace->id])->save();

    $this->actingAs($member)->post(route('billing.checkout'), ['plan' => $this->pro->ulid, 'provider' => 'stripe'])->assertForbidden();
});

test('a provider that cannot open a payment page leaves the plan alone and says so', function () {
    Http::fake(['api.stripe.com/*' => Http::response([], 500)]);

    $this->actingAs($this->owner)->post(route('billing.checkout'), ['plan' => $this->pro->ulid, 'provider' => 'stripe'])
        ->assertSessionHasErrors('plan');

    expect($this->workspace->fresh()->currentSubscription->plan->is($this->free))->toBeTrue();
});

test('PayPal keys open a PayPal order in the right mode', function () {
    config(['services.plan_payments.stripe.secret_key' => null, 'services.plan_payments.paypal.client_id' => 'cid', 'services.plan_payments.paypal.client_secret' => 'csecret']);
    Http::fake([
        'api-m.paypal.com/v1/oauth2/token' => Http::response([], 401),
        'api-m.sandbox.paypal.com/v1/oauth2/token' => Http::response(['access_token' => 'tok']),
        'api-m.sandbox.paypal.com/v2/checkout/orders' => Http::response(['id' => 'ord_1', 'links' => [['rel' => 'approve', 'href' => 'https://sandbox.paypal.com/approve/ord_1']]]),
    ]);

    $this->actingAs($this->owner)->post(route('billing.checkout'), ['plan' => $this->pro->ulid, 'provider' => 'paypal'])
        ->assertRedirect('https://sandbox.paypal.com/approve/ord_1');

    expect(PlanPayment::sole()->external_id)->toBe('ord_1');
});

test('the admin can switch checkout on and test the keys', function () {
    config(['plans.checkout.enabled' => false, 'services.plan_payments.stripe.secret_key' => null]);
    $admin = User::factory()->withWorkspace()->create();
    $admin->forceFill(['is_admin' => true])->save();
    $this->actingAs($admin)->withSession(['auth.password_confirmed_at' => time()]);

    $this->put(route('admin.settings.update', 'plan_payments'), ['plan_checkout' => true, 'plan_stripe_key' => 'sk_test_platform123'])
        ->assertRedirect(route('admin.settings.index'));

    expect(config('plans.checkout.enabled'))->toBeTrue()
        ->and(config('services.plan_payments.stripe.secret_key'))->toBe('sk_test_platform123');

    Http::fake(['api.stripe.com/*' => Http::response(['data' => []])]);
    $this->post(route('admin.settings.test', 'plan_payments'))->assertRedirect();
    Http::assertSent(fn (Request $request) => $request->hasHeader('Authorization', 'Bearer sk_test_platform123'));
});
