<?php

namespace App\Http\Controllers;

use App\Models\Invoice;
use App\Services\Agency\Billing;
use App\Services\Agency\InvoicePdf;
use Illuminate\Http\Response as HttpResponse;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The page a client opens from an invoice link: what they owe and how to
 * pay the agency.
 */
class PublicInvoiceController extends Controller
{
    public function show(string $token): Response
    {
        $invoice = Invoice::where('token', $token)->with(['client', 'workspace'])->firstOrFail();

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
