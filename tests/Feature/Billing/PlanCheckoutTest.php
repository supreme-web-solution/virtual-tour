<?php

use App\Enums\SubscriptionStatus;
use App\Enums\WorkspaceRole;
use App\Mail\PlanPaymentFailedMail;
use App\Models\Plan;
use App\Models\PlanPayment;
use App\Models\User;
use App\Models\Workspace;
use App\Services\Billing\SubscriptionService;
use App\Services\Credits\CreditService;
use Illuminate\Http\Client\Factory;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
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

/** Stripe's answers for a monthly subscription, in whatever state it is in. */
function fakePlanStripe(string $status = 'active', int $amount = 4900, ?int $periodEnd = null, string $invoice = 'paid'): void
{
    test()->stripe = (object) ['status' => $status, 'amount' => $amount, 'periodEnd' => $periodEnd ?? now()->addMonthNoOverflow()->timestamp, 'invoice' => $invoice];

    Http::fake(function (Request $request) {
        $stripe = test()->stripe;
        $url = $request->url();

        return match (true) {
            str_ends_with($url, '/checkout/sessions') => Http::response(['id' => 'cs_plan', 'url' => 'https://checkout.stripe.com/pay/cs_plan']),
            str_contains($url, '/checkout/sessions/cs_plan') => Http::response(['status' => 'complete', 'subscription' => 'sub_1']),
            str_contains($url, '/billing_portal/sessions') => Http::response(['url' => 'https://billing.stripe.com/portal']),
            $request->method() === 'DELETE' => Http::response(['status' => 'canceled']),
            default => Http::response([
                'status' => $stripe->status,
                'customer' => 'cus_1',
                'current_period_end' => $stripe->periodEnd,
                'latest_invoice' => ['status' => $stripe->invoice],
                'items' => ['data' => [['price' => ['unit_amount' => $stripe->amount, 'currency' => 'usd']]]],
            ]),
        };
    });
}

/** Changes what Stripe says from now on. */
function stripeNowSays(string $status, ?int $periodEnd = null, string $invoice = 'paid'): void
{
    test()->stripe->status = $status;
    test()->stripe->invoice = $invoice;
    test()->stripe->periodEnd = $periodEnd ?? test()->stripe->periodEnd;
}

function balance(): int
{
    return app(CreditService::class)->wallet(test()->workspace->id)->balance;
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
        ->and($subscription->auto_renew)->toBeTrue()
        ->and($subscription->provider_reference)->toBe('sub_1')
        ->and($subscription->current_period_end->isSameDay(now()->addMonth()))->toBeTrue()
        ->and(PlanPayment::sole()->status)->toBe('paid')
        ->and(PlanPayment::sole()->subscription_id)->toBe($subscription->id)
        ->and(app(CreditService::class)->wallet($this->workspace->id)->balance)->toBe(510);

    Http::assertSent(fn (Request $request) => $request->method() === 'POST' && $request['mode'] === 'subscription' && $request['line_items'][0]['price_data']['unit_amount'] === 4900);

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
    'unpaid' => ['incomplete', 4900],
    'wrong price' => ['active', 100],
]);

test('the next month starts, with its credits, only once Stripe has been paid', function () {
    fakePlanStripe();
    payForPlan($this->pro);
    $next = now()->addMonthsNoOverflow(2)->timestamp;

    $this->travel(32)->days();
    stripeNowSays('active', $next, invoice: 'open');
    $this->subscriptions->renewDue();
    expect(balance())->toBe(510);

    stripeNowSays('active', $next);
    $this->subscriptions->renewDue();
    $this->subscriptions->renewDue();

    expect(balance())->toBe(1010)
        ->and($this->workspace->fresh()->currentSubscription->current_period_end->timestamp)->toBe($next)
        ->and(PlanPayment::where('status', 'paid')->count())->toBe(2);
});

test('a failed payment keeps the plan for the grace period, then ends it', function () {
    Mail::fake();
    config(['plans.checkout.grace_days' => 5]);
    fakePlanStripe();
    payForPlan($this->pro);

    $this->travel(32)->days();
    stripeNowSays('past_due');
    $this->subscriptions->renewDue();

    $subscription = $this->workspace->fresh()->currentSubscription;
    expect($subscription->status)->toBe(SubscriptionStatus::PastDue)
        ->and($subscription->plan->is($this->pro))->toBeTrue()
        ->and($subscription->grace_ends_at->isSameDay(now()->addDays(5)))->toBeTrue();
    Mail::assertQueued(PlanPaymentFailedMail::class, 1);

    $this->travel(6)->days();
    $this->subscriptions->renewDue();

    expect($this->workspace->fresh()->currentSubscription->plan->is($this->free))->toBeTrue();
    Http::assertSent(fn (Request $request) => $request->method() === 'DELETE' && str_contains($request->url(), 'subscriptions/sub_1'));
});

test('a late payment inside the grace period carries on as before', function () {
    Mail::fake();
    fakePlanStripe();
    payForPlan($this->pro);

    $this->travel(32)->days();
    stripeNowSays('past_due');
    $this->subscriptions->renewDue();
    stripeNowSays('active', now()->addMonth()->timestamp);
    $this->subscriptions->renewDue();

    expect($this->workspace->fresh()->currentSubscription->status)->toBe(SubscriptionStatus::Active)
        ->and($this->workspace->fresh()->currentSubscription->grace_ends_at)->toBeNull()
        ->and(balance())->toBe(1010);
});

test('the plan stays when Stripe cannot be reached', function () {
    fakePlanStripe();
    payForPlan($this->pro);
    $this->travel(40)->days();
    Http::swap(new Factory);
    Http::fake(['*' => Http::response([], 500)]);

    $this->subscriptions->renewDue();

    expect($this->workspace->fresh()->currentSubscription->plan->is($this->pro))->toBeTrue();
});

test('cancelling stops the charge and keeps the plan until the paid month ends', function () {
    fakePlanStripe();
    payForPlan($this->pro);

    $this->post(route('billing.subscription.cancel'))->assertRedirect(route('billing.index'));

    Http::assertSent(fn (Request $request) => $request->method() === 'DELETE');
    expect($this->workspace->fresh()->currentSubscription->plan->is($this->pro))->toBeTrue()
        ->and($this->workspace->fresh()->currentSubscription->auto_renew)->toBeFalse();

    $this->travel(35)->days();
    $this->subscriptions->renewDue();

    expect($this->workspace->fresh()->currentSubscription->plan->is($this->free))->toBeTrue();
});

test('subscribing again after cancelling charges only after the paid days, with no extra credits', function () {
    fakePlanStripe();
    payForPlan($this->pro);
    $this->post(route('billing.subscription.cancel'));
    stripeNowSays('trialing', now()->addMonthNoOverflow()->timestamp);

    payForPlan($this->pro);

    Http::assertSent(fn (Request $request) => $request->method() === 'POST' && ($request['subscription_data']['trial_period_days'] ?? 0) >= 28);
    expect($this->workspace->fresh()->currentSubscription->status)->toBe(SubscriptionStatus::Active)
        ->and(balance())->toBe(510);
});

test('a free trial charges nothing, gives the trial credits and happens once', function () {
    config(['plans.checkout.trial_days' => 14, 'plans.checkout.trial_credits' => 40]);
    fakePlanStripe('trialing', periodEnd: now()->addDays(14)->timestamp);

    payForPlan($this->pro);

    $subscription = $this->workspace->fresh()->currentSubscription;
    expect($subscription->status)->toBe(SubscriptionStatus::Trialing)
        ->and(balance())->toBe(50)
        ->and(PlanPayment::sole()->amount_cents)->toBe(0);
    Http::assertSent(fn (Request $request) => $request->method() === 'POST' && ($request['subscription_data']['trial_period_days'] ?? 0) === 14);

    $this->actingAs($this->owner)->get(route('billing.index'))
        ->assertInertia(fn (Assert $page) => $page->where('checkout.trial_days', 0));

    // The trial ends and the first month is paid.
    $this->travel(15)->days();
    stripeNowSays('active', now()->addMonth()->timestamp);
    $this->subscriptions->renewDue();

    expect($this->workspace->fresh()->currentSubscription->status)->toBe(SubscriptionStatus::Active)
        ->and(balance())->toBe(550);
});

test('giving a plan by hand stops the card being charged', function () {
    fakePlanStripe();
    payForPlan($this->pro);

    $this->subscriptions->assign($this->workspace->fresh(), $this->contact, null);

    Http::assertSent(fn (Request $request) => $request->method() === 'DELETE' && str_contains($request->url(), 'subscriptions/sub_1'));
});

test('the card can be changed at Stripe', function () {
    fakePlanStripe();
    payForPlan($this->pro);

    $this->post(route('billing.subscription.card'))->assertRedirect('https://billing.stripe.com/portal');
});

test('months paid for one at a time before subscriptions still just end', function () {
    $this->subscriptions->assign($this->workspace, $this->pro, null, periodEnd: now()->addMonth(), provider: 'stripe', autoRenew: false);
    $manual = Workspace::factory()->create();
    $this->subscriptions->assign($manual, $this->pro, null, periodEnd: now()->subDay());

    $this->travel(35)->days();
    $result = $this->subscriptions->renewDue();

    expect($result['ended'])->toBe(1)
        ->and($this->workspace->fresh()->currentSubscription->plan->is($this->free))->toBeTrue()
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

test('PayPal keys start a PayPal subscription in the right mode', function () {
    config(['services.plan_payments.stripe.secret_key' => null, 'services.plan_payments.paypal.client_id' => 'cid', 'services.plan_payments.paypal.client_secret' => 'csecret']);
    Http::fake([
        'api-m.paypal.com/v1/oauth2/token' => Http::response([], 401),
        'api-m.sandbox.paypal.com/v1/oauth2/token' => Http::response(['access_token' => 'tok']),
        'api-m.sandbox.paypal.com/v1/catalogs/products' => Http::response(['id' => 'prod_1']),
        'api-m.sandbox.paypal.com/v1/billing/plans' => Http::response(['id' => 'P-1']),
        'api-m.sandbox.paypal.com/v1/billing/subscriptions' => Http::response(['id' => 'I-1', 'links' => [['rel' => 'approve', 'href' => 'https://sandbox.paypal.com/approve/I-1']]]),
    ]);

    $this->actingAs($this->owner)->post(route('billing.checkout'), ['plan' => $this->pro->ulid, 'provider' => 'paypal'])
        ->assertRedirect('https://sandbox.paypal.com/approve/I-1');

    expect(PlanPayment::sole()->external_id)->toBe('I-1');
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
