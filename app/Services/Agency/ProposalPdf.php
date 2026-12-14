<?php

namespace App\Services\Agency;

use App\Http\Controllers\ProposalController;
use App\Models\Proposal;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Number;
use Illuminate\Support\Str;
use Throwable;

/**
 * Renders a proposal as a PDF file in the agency's branding, for download
 * and for attaching to the proposal email. Remote loading stays off in
 * dompdf; the logo is fetched here and embedded.
 */
class ProposalPdf
{
    /** Largest logo we will embed, in bytes. */
    protected const MAX_LOGO_BYTES = 2_000_000;

    public function render(Proposal $proposal): string
    {
        $agency = ProposalController::agency($proposal->workspace);
        $accent = is_string($agency['color']) && preg_match('/^#[0-9a-f]{6}$/i', $agency['color']) ? $agency['color'] : '#0f766e';

        return Pdf::loadView('pdf.proposal', [
            'proposal' => $proposal,
            'document' => $proposal->toDocument(),
            'status' => $proposal->currentStatus(),
            'agency' => $agency,
            'logo' => $this->logo($agency['logo_url']),
            'accent' => $accent,
            'money' => fn (int $cents): string => $this->money($cents, $proposal->currency),
        ])->setPaper('a4')->setOption('isFontSubsettingEnabled', true)->output();
    }

    public function filename(Proposal $proposal): string
    {
        return Str::slug($proposal->title ?: 'proposal').'.pdf';
    }

    public function money(int $cents, string $currency): string
    {
        $amount = $cents / 100;

        return (string) Number::currency($amount, $currency, precision: $cents % 100 === 0 ? 0 : 2);
    }

    /**
     * The logo as a data URI, or null when it can't be fetched.
     */
    protected function logo(?string $url): ?string
    {
        if (! $url || ! str_starts_with($url, 'https://')) {
            return null;
        }

        return Cache::remember('proposal-pdf-logo:'.sha1($url), now()->addDay(), function () use ($url): ?string {
            try {
                $response = Http::timeout(5)->connectTimeout(3)->get($url);
            } catch (Throwable) {
                return null;
            }

            $type = strtolower(trim(explode(';', (string) $response->header('Content-Type'))[0]));

            if (! $response->successful() || ! in_array($type, ['image/png', 'image/jpeg', 'image/gif'], true) || strlen($response->body()) > self::MAX_LOGO_BYTES) {
                return null;
            }

            return 'data:'.$type.';base64,'.base64_encode($response->body());
        });
    }
}
