<?php

namespace App\Http\Controllers;

use App\Enums\PaymentProvider;
use App\Models\Invoice;
use App\Models\InvoicePayment;
use App\Models\PaymentAccount;
use App\Services\Payments\OnlinePayments;
use App\Services\Payments\PaymentException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;

/**
 * A client paying from their invoice link, and providers telling us to look.
 */
class InvoicePaymentController extends Controller
{
    public function __construct(protected OnlinePayments $payments) {}

    public function store(string $token, PaymentProvider $provider): SymfonyResponse
    {
        $invoice = Invoice::where('token', $token)->with(['client', 'workspace.owner'])->firstOrFail();

        // An earlier attempt may already have gone through: never charge twice.
        $earlier = InvoicePayment::where('invoice_id', $invoice->id)->where('status', 'pending')
            ->where('created_at', '>=', now()->subDay())->latest('id')->limit(3)->get();

        if ($earlier->contains(fn (InvoicePayment $payment): bool => $this->payments->confirm($payment) === 'paid')) {
            return to_route('invoices.public', [$token, 'payment' => 'paid']);
        }

        $account = $this->payments->options($invoice->refresh())->firstWhere('provider', $provider) ?? abort(404);

        try {
            return Inertia::location($this->payments->start($invoice, $account));
        } catch (PaymentException $exception) {
            return back()->withErrors(['payment' => $exception->getMessage()]);
        }
    }

    public function complete(string $token, string $reference): RedirectResponse
    {
        $invoice = Invoice::where('token', $token)->firstOrFail();
        $payment = InvoicePayment::where('invoice_id', $invoice->id)->where('reference', $reference)->firstOrFail();

        return to_route('invoices.public', [$token, 'payment' => $this->payments->confirm($payment)]);
    }

    /**
     * Nothing in the message is believed: it only says which attempt to ask the
     * provider about, so no signing secret has to be set up.
     */
    public function webhook(Request $request, string $key): Response
    {
        $account = PaymentAccount::where('webhook_key', $key)->firstOrFail();

        $mentioned = array_values(array_filter(array_map(
            fn (string $path): mixed => $request->input($path),
            ['data.object.id', 'resource.id', 'resource.supplementary_data.related_ids.order_id'],
        ), fn (mixed $value): bool => is_string($value) && $value !== ''));

        if ($mentioned !== []) {
            InvoicePayment::where('payment_account_id', $account->id)->where('status', 'pending')
                ->whereIn('external_id', $mentioned)
                ->get()
                ->each(fn (InvoicePayment $payment) => $this->payments->confirm($payment));
        }

        return response('ok');
    }
}
