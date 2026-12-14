<?php

namespace App\Services\Agency;

use App\Http\Controllers\ProposalController;
use App\Models\Invoice;
use Barryvdh\DomPDF\Facade\Pdf;

/**
 * An invoice (or, once paid, a receipt) as a PDF in the agency's branding.
 */
class InvoicePdf
{
    public function __construct(protected Billing $billing) {}

    public function render(Invoice $invoice): string
    {
        $agency = ProposalController::agency($invoice->workspace);
        $accent = is_string($agency['color']) && preg_match('/^#[0-9a-f]{6}$/i', $agency['color']) ? $agency['color'] : '#0f766e';

        return Pdf::loadView('pdf.invoice', [
            'invoice' => $invoice,
            'agency' => $agency,
            'accent' => $accent,
            'settings' => Billing::settings($invoice->workspace),
            'money' => fn (int $cents): string => $this->billing->money($cents, $invoice->currency),
        ])->setPaper('a4')->setOption('isFontSubsettingEnabled', true)->output();
    }
}
