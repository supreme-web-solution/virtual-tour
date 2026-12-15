<?php

namespace App\Http\Controllers;

use App\Models\Invoice;
use App\Models\InvoicePayment;
use App\Models\PaymentAccount;
use App\Services\Agency\Billing;
use App\Services\Agency\InvoicePdf;
use App\Services\Payments\OnlinePayments;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The page a client opens from an invoice link: what they owe and how to
 * pay the agency.
 */
class PublicInvoiceController extends Controller
{
    public function show(Request $request, OnlinePayments $payments, string $token): Response
    {
        $invoice = Invoice::where('token', $token)->with(['client', 'workspace'])->firstOrFail();
        $notice = in_array($request->query('payment'), ['paid', 'pending', 'failed', 'cancelled'], true) ? (string) $request->query('payment') : null;

        // While the page waits for a confirmation, ask the provider again.
        if ($notice === 'pending') {
            $latest = InvoicePayment::where('invoice_id', $invoice->id)->where('status', 'pending')->latest('id')->first();

            if ($latest !== null && ($latest->checked_at === null || $latest->checked_at->lt(now()->subSeconds(10)))) {
                $payments->confirm($latest);
                $invoice->refresh();
            }
        }

        $options = $payments->options($invoice);

        return Inertia::render('public/Invoice', [
            'invoice' => [
                ...$invoice->toRow(),
                'items' => $invoice->items,
                'notes' => $invoice->notes,
                'created_at' => $invoice->created_at?->toDateString(),
                'client' => $invoice->client->name,
            ],
            'agency' => ProposalController::agency($invoice->workspace),
            'payment' => array_intersect_key(Billing::settings($invoice->workspace), ['payment_link' => true, 'instructions' => true]),
            'online' => $options->map(fn (PaymentAccount $account): array => [
                'provider' => $account->provider->value,
                'label' => $account->provider->label(),
                'test_mode' => $account->isTestMode(),
            ])->values(),
            'notice' => $notice,
            'payUrl' => route('invoices.public', $token).'/pay',
            'pdfUrl' => route('invoices.public.pdf', $token),
        ]);
    }

    public function pdf(string $token, InvoicePdf $pdf): HttpResponse
    {
        $invoice = Invoice::where('token', $token)->with(['client', 'workspace'])->firstOrFail();

        return response($pdf->render($invoice), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="'.strtolower($invoice->number).'.pdf"',
        ]);
    }
}
