<?php

namespace App\Services\Payments;

use App\Enums\ActivityType;
use App\Enums\InvoiceStatus;
use App\Enums\PaymentProvider;
use App\Mail\ClientMail;
use App\Models\Invoice;
use App\Models\InvoicePayment;
use App\Models\PaymentAccount;
use App\Models\Workspace;
use App\Services\Agency\Billing;
use App\Services\Agency\CrmTimeline;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Throwable;

/**
 * Clients paying invoices by card, into the agency's own provider account.
 * An invoice is only marked paid when the provider confirms the exact amount.
 */
class OnlinePayments
{
    /** How long an unfinished attempt keeps being checked. */
    public const CHECK_FOR_DAYS = 3;

    public function __construct(protected Billing $billing, protected CrmTimeline $timeline) {}

    /**
     * Connect or re-key a provider. The keys are tried before they are saved.
     *
     * @param  array<string, string>  $credentials
     *
     * @throws PaymentException
     */
    public function connect(Workspace $workspace, PaymentProvider $provider, array $credentials): PaymentAccount
    {
        $credentials = $provider->gateway()->verify(array_map('trim', $credentials));
        $account = PaymentAccount::where('workspace_id', $workspace->id)->where('provider', $provider)->first()
            ?? (new PaymentAccount)->forceFill(['workspace_id' => $workspace->id, 'provider' => $provider, 'webhook_key' => Str::random(40), 'enabled' => true]);

        $account->forceFill(['credentials' => $credentials])->save();

        return $account;
    }

    /**
     * The accounts a client can pay this invoice through.
     *
     * @return Collection<int, PaymentAccount>
     */
    public function options(Invoice $invoice): Collection
    {
        if ($invoice->status !== InvoiceStatus::Open) {
            return collect();
        }

        return PaymentAccount::where('workspace_id', $invoice->workspace_id)->where('enabled', true)->orderBy('id')->get()
            ->filter(fn (PaymentAccount $account): bool => in_array($invoice->currency, $account->provider->currencies(), true))
            ->values()
            ->toBase();
    }

    /**
     * @return string The provider's payment page.
     *
     * @throws PaymentException
     */
    public function start(Invoice $invoice, PaymentAccount $account): string
    {
        $payment = InvoicePayment::create([
            'invoice_id' => $invoice->id,
            'payment_account_id' => $account->id,
            'provider' => $account->provider,
            'reference' => 'tv-'.Str::lower(Str::random(28)),
            'amount_cents' => $invoice->total_cents,
            'currency' => $invoice->currency,
            'status' => 'pending',
        ]);

        $started = $account->provider->gateway()->start(Charge::of($payment), $account->credentials, new Checkout(
            title: __('Invoice :number — :agency', ['number' => $invoice->number, 'agency' => $invoice->workspace->brandName()]),
            customerEmail: $invoice->client->email ?: $invoice->workspace->owner->email,
            returnUrl: route('invoices.public.return', [$invoice->token, $payment->reference]),
            cancelUrl: route('invoices.public', [$invoice->token, 'payment' => 'cancelled']),
        ));

        $payment->update(['external_id' => $started['external_id']]);

        return $started['url'];
    }

    /**
     * Ask the provider about an attempt and act on the answer. Safe to call
     * any number of times, from anywhere.
     *
     * @return string paid, pending or failed
     */
    public function confirm(InvoicePayment $payment): string
    {
        $account = $payment->account;

        if ($payment->status !== 'pending' || $account === null) {
            return $payment->status;
        }

        try {
            $state = $payment->provider->gateway()->check(Charge::of($payment), $account->credentials);
        } catch (PaymentException) {
            return 'pending';
        }

        $payment->update(['checked_at' => now(), 'status' => $state->status === 'failed' ? 'failed' : 'pending']);

        if ($state->status !== 'paid') {
            return $state->status;
        }

        if ($state->amountCents !== $payment->amount_cents || $state->currency !== $payment->currency) {
            Log::warning('A payment did not match its invoice.', ['payment_id' => $payment->id]);

            return 'pending';
        }

        $outcome = DB::transaction(function () use ($payment): ?string {
            $invoice = Invoice::whereKey($payment->invoice_id)->lockForUpdate()->firstOrFail();

            // Only the first confirmation of an attempt counts.
            if (InvoicePayment::whereKey($payment->id)->where('status', 'pending')->update(['status' => 'paid', 'paid_at' => now()]) === 0) {
                return null;
            }

            if ($invoice->status !== InvoiceStatus::Open) {
                return 'extra';
            }

            $this->billing->markPaid($invoice, $payment->provider->value, now());

            return 'settled';
        });

        $payment->refresh();

        if ($outcome !== null) {
            $this->tell($payment, extra: $outcome === 'extra');
        }

        return 'paid';
    }

    /**
     * Catch payments where the client closed the tab before coming back.
     *
     * @return int how many turned out to be paid
     */
    public function checkPending(?PaymentAccount $only = null): int
    {
        return InvoicePayment::query()
            ->where('status', 'pending')
            ->where('created_at', '>=', now()->subDays(self::CHECK_FOR_DAYS))
            ->whereNotNull('payment_account_id')
            ->when($only, fn ($query) => $query->where('payment_account_id', $only?->id))
            ->with('account')
            ->get()
            ->filter(fn (InvoicePayment $payment): bool => $this->confirm($payment) === 'paid')
            ->count();
    }

    /**
     * Receipt to the client and news to the agency. A failed email never
     * undoes a recorded payment.
     */
    protected function tell(InvoicePayment $payment, bool $extra): void
    {
        $invoice = $payment->invoice()->with(['client', 'workspace.owner'])->firstOrFail();
        $workspace = $invoice->workspace;
        $owner = $workspace->owner;
        $client = $invoice->client;
        $amount = $this->billing->money($payment->amount_cents, $payment->currency);
        $details = ['client' => $client->name, 'amount' => $amount, 'provider' => $payment->provider->label(), 'number' => $invoice->number];

        if ($extra) {
            $this->timeline->record($client, ActivityType::InvoicePaid, null, ['subject' => __(':number was paid again (:amount via :provider). Refund it in :provider.', $details)]);
        }

        $messages = [[
            $owner->email,
            $extra ? __('Please refund: invoice :number was paid twice', $details) : __(':client paid :amount', $details),
            $extra
                ? __(':client paid :amount through :provider for invoice :number, which was already settled or cancelled. Refund it from your :provider account.', $details)
                : __(':client paid invoice :number (:amount) through :provider. The money is in your :provider account.', $details),
            route('invoices.index'),
            __('Open invoices'),
        ]];

        if (! $extra && $client->email) {
            $messages[] = [
                $client->email,
                __('Receipt for invoice :number', $details),
                __("Thank you. We received your payment of :amount for invoice :number.\n\n:agency", [...$details, 'agency' => $workspace->brandName()]),
                $invoice->publicUrl(),
                __('View receipt'),
            ];
        }

        foreach ($messages as [$to, $subject, $body, $url, $label]) {
            try {
                Mail::to($to)->send(ClientMail::compose($workspace, $owner, $subject, $body, $url, $label));
            } catch (Throwable $exception) {
                report($exception);
            }
        }
    }
}
