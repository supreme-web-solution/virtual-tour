<?php

namespace App\Http\Controllers;

use App\Models\Proposal;
use App\Services\Agency\ProposalPdf;
use App\Services\Agency\ProposalTracker;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The page a business opens from the proposal link: read it, download it as
 * a PDF, and accept or decline. Visits by the agency's own team don't count
 * as views.
 */
class PublicProposalController extends Controller
{
    public function __construct(protected ProposalTracker $tracker) {}

    public function show(Request $request, string $token): Response
    {
        $proposal = $this->find($token);
        $isTeam = $request->user()?->roleIn($proposal->workspace_id) !== null;

        // Drafts are only visible to the team, for previewing.
        abort_if($proposal->status->value === 'draft' && ! $isTeam, 404);

        if (! $isTeam) {
            $this->tracker->viewed($proposal);
        }

        return Inertia::render('public/Proposal', [
            'proposal' => [
                ...$proposal->toDocument(),
                'status' => $proposal->currentStatus()->value,
                'accepted_by' => $proposal->accepted_by,
                'responded_at' => $proposal->responded_at?->toIso8601String(),
            ],
            'agency' => ProposalController::agency($proposal->workspace),
            'token' => $token,
            'preview' => $isTeam,
        ]);
    }

    /**
     * Download the proposal as a PDF. Not counted as a view.
     */
    public function pdf(Request $request, string $token, ProposalPdf $pdf): HttpResponse
    {
        $proposal = $this->find($token);
        abort_if($proposal->status->value === 'draft' && $request->user()?->roleIn($proposal->workspace_id) === null, 404);

        return response($pdf->render($proposal), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="'.$pdf->filename($proposal).'"',
        ]);
    }

    public function accept(Request $request, string $token): RedirectResponse
    {
        $proposal = $this->answerable($token);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'agree' => ['accepted'],
        ]);

        $this->tracker->accept($proposal, trim($data['name']));

        return back();
    }

    public function decline(Request $request, string $token): RedirectResponse
    {
        $proposal = $this->answerable($token);
        $data = $request->validate(['reason' => ['nullable', 'string', 'max:1000']]);

        $this->tracker->decline($proposal, filled($data['reason'] ?? null) ? trim((string) $data['reason']) : null);

        return back();
    }

    protected function find(string $token): Proposal
    {
        return Proposal::where('token', $token)->with(['workspace', 'prospect', 'client'])->firstOrFail();
    }

    protected function answerable(string $token): Proposal
    {
        $proposal = $this->find($token);

        if (! $proposal->isAnswerable()) {
            throw ValidationException::withMessages(['name' => $proposal->currentStatus()->value === 'expired'
                ? __('This proposal has expired. Please contact :agency for an updated one.', ['agency' => $proposal->workspace->brandName()])
                : __('This proposal can no longer be answered.')]);
        }

        return $proposal;
    }
}
