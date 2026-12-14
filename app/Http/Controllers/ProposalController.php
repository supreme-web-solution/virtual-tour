<?php

namespace App\Http\Controllers;

use App\Enums\GenerationType;
use App\Enums\ProposalStatus;
use App\Http\Controllers\Concerns\ResolvesCurrentWorkspace;
use App\Mail\ProposalMail;
use App\Models\Client;
use App\Models\MediaAsset;
use App\Models\Proposal;
use App\Models\Prospect;
use App\Models\ServicePackage;
use App\Models\Workspace;
use App\Services\ActivityLogger;
use App\Services\Agency\ProposalBuilder;
use App\Services\Agency\ProposalPdf;
use App\Services\Agency\ProposalTracker;
use App\Services\Agency\ProposalWriter;
use App\Services\Credits\CreditService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Throwable;

/**
 * The agency's proposals: draft from a prospect or client, write with AI,
 * send, and follow whether the business opened and answered it.
 */
class ProposalController extends Controller
{
    use ResolvesCurrentWorkspace;

    public function __construct(protected ActivityLogger $activity, protected ProposalTracker $tracker) {}

    public function index(Request $request): Response
    {
        [, $workspace, $role] = $this->workspaceContext($request);
        $status = ProposalStatus::tryFrom((string) $request->query('status'));

        $proposals = Proposal::where('workspace_id', $workspace->id)
            ->with(['prospect:id,ulid,name', 'client:id,ulid,name'])
            ->latest()
            ->limit(300)
            ->get();

        $rows = $proposals
            ->filter(fn (Proposal $proposal): bool => $status === null || $proposal->currentStatus() === $status)
            ->values()
            ->map(fn (Proposal $proposal): array => [
                'id' => $proposal->ulid,
                'title' => $proposal->title,
                'business' => $proposal->subject()->name ?? $proposal->recipient_name,
                'total_cents' => $proposal->total_cents,
                'currency' => $proposal->currency,
                'status' => $proposal->currentStatus()->value,
                'view_count' => $proposal->view_count,
                'sent_at' => $proposal->sent_at?->toIso8601String(),
                'updated_at' => $proposal->updated_at?->toIso8601String(),
            ]);

        return Inertia::render('proposals/Index', [
            'proposals' => $rows,
            'counts' => collect(ProposalStatus::cases())->mapWithKeys(fn (ProposalStatus $case): array => [
                $case->value => $proposals->filter(fn (Proposal $proposal): bool => $proposal->currentStatus() === $case)->count(),
            ]),
            'filters' => ['status' => $status?->value],
            'canEdit' => $role->canEdit(),
        ]);
    }

    /**
     * Start a proposal for a prospect or client, optionally from a package.
     */
    public function store(Request $request, ProposalBuilder $builder): RedirectResponse
    {
        [$user, $workspace] = $this->workspaceContext($request, 'edit');

        $data = $request->validate([
            'prospect' => ['required_without:client', 'nullable', 'string'],
            'client' => ['required_without:prospect', 'nullable', 'string'],
            'package' => ['nullable', 'string'],
        ]);

        $for = filled($data['client'] ?? null)
            ? Client::where('workspace_id', $workspace->id)->where('ulid', $data['client'])->firstOrFail()
            : Prospect::where('workspace_id', $workspace->id)->where('ulid', $data['prospect'])->firstOrFail();

        $proposal = $builder->draft($for, $user, $this->findPackage($workspace, $data['package'] ?? null));
        $this->activity->log($workspace->id, $user, 'proposal.created', "Started a proposal for {$for->name}", $proposal);

        return to_route('proposals.edit', $proposal);
    }

    public function edit(Request $request, Proposal $proposal, ProposalWriter $writer, CreditService $credits): Response
    {
        [, $workspace, $role] = $this->workspaceContext($request);
        $this->ensureBelongs($proposal, $workspace);
        $proposal->load(['prospect:id,ulid,name,workspace_id,client_id', 'client:id,ulid,name', 'package:id,ulid']);
        $subject = $proposal->subject();

        return Inertia::render('proposals/Edit', [
            'proposal' => [
                'id' => $proposal->ulid,
                ...$proposal->toDocument(),
                'recipient_email' => $proposal->recipient_email,
                'package' => $proposal->package?->ulid,
                'status' => $proposal->currentStatus()->value,
                'public_url' => $proposal->publicUrl(),
                'sent_at' => $proposal->sent_at?->toIso8601String(),
                'first_viewed_at' => $proposal->first_viewed_at?->toIso8601String(),
                'last_viewed_at' => $proposal->last_viewed_at?->toIso8601String(),
                'view_count' => $proposal->view_count,
                'responded_at' => $proposal->responded_at?->toIso8601String(),
                'accepted_by' => $proposal->accepted_by,
                'decline_reason' => $proposal->decline_reason,
                'for' => $subject === null ? null : [
                    'type' => $subject instanceof Client ? 'client' : 'prospect',
                    'id' => $subject->ulid,
                    'name' => $subject->name,
                ],
            ],
            'agency' => $this->agency($workspace),
            'packages' => $workspace->servicePackages()->where('is_active', true)->orderBy('position')->get()
                ->map(fn (ServicePackage $package): array => ['value' => $package->ulid, 'label' => $package->name]),
            'ai' => [
                'available' => $writer->isAvailable(),
                'cost' => GenerationType::Proposal->credits(),
                'credits' => $credits->available($workspace->id),
            ],
            'canEdit' => $role->canEdit(),
        ]);
    }

    public function update(Request $request, Proposal $proposal): RedirectResponse
    {
        [, $workspace] = $this->workspaceContext($request, 'edit');
        $this->ensureBelongs($proposal, $workspace);
        $this->ensureEditable($proposal);

        $data = $request->validate([
            'title' => ['required', 'string', 'max:160'],
            'recipient_name' => ['nullable', 'string', 'max:120'],
            'recipient_email' => ['nullable', 'email', 'max:255'],
            'valid_until' => ['nullable', 'date', 'after_or_equal:today'],
            'currency' => ['required', 'string', 'size:3', 'alpha'],
            'content' => ['required', 'array'],
            'content.overview' => ['nullable', 'string', 'max:5000'],
            'content.solution' => ['nullable', 'string', 'max:5000'],
            'content.scope' => ['array', 'max:20'],
            'content.scope.*' => ['nullable', 'string', 'max:300'],
            'content.deliverables' => ['array', 'max:20'],
            'content.deliverables.*' => ['nullable', 'string', 'max:300'],
            'content.timeline' => ['nullable', 'string', 'max:2000'],
            'content.payment_terms' => ['nullable', 'string', 'max:2000'],
            'content.terms' => ['nullable', 'string', 'max:5000'],
            'items' => ['required', 'array', 'min:1', 'max:20'],
            'items.*.name' => ['required', 'string', 'max:160'],
            'items.*.description' => ['nullable', 'string', 'max:500'],
            'items.*.price_cents' => ['required', 'integer', 'min:0', 'max:100000000000'],
        ]);

        $proposal->fill([
            'title' => $data['title'],
            'recipient_name' => $data['recipient_name'] ?? null,
            'recipient_email' => $data['recipient_email'] ?? null,
            'valid_until' => $data['valid_until'] ?? null,
            'currency' => strtoupper($data['currency']),
            'content' => [
                'overview' => trim((string) ($data['content']['overview'] ?? '')),
                'solution' => trim((string) ($data['content']['solution'] ?? '')),
                'scope' => $this->lines($data['content']['scope'] ?? []),
                'deliverables' => $this->lines($data['content']['deliverables'] ?? []),
                'timeline' => trim((string) ($data['content']['timeline'] ?? '')),
                'payment_terms' => trim((string) ($data['content']['payment_terms'] ?? '')),
                'terms' => trim((string) ($data['content']['terms'] ?? '')),
            ],
            'items' => array_map(fn (array $item): array => [
                'name' => trim($item['name']),
                'description' => filled($item['description'] ?? null) ? trim((string) $item['description']) : null,
                'price_cents' => (int) $item['price_cents'],
            ], array_values($data['items'])),
        ])->save();

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Proposal saved.')]);

        return back();
    }

    /**
     * Swap the price and scope for another package.
     */
    public function applyPackage(Request $request, Proposal $proposal, ProposalBuilder $builder): RedirectResponse
    {
        [, $workspace] = $this->workspaceContext($request, 'edit');
        $this->ensureBelongs($proposal, $workspace);
        $this->ensureEditable($proposal);

        $data = $request->validate(['package' => ['required', 'string']]);
        $package = ServicePackage::where('workspace_id', $workspace->id)->where('ulid', $data['package'])->firstOrFail();

        $builder->applyPackage($proposal, $package);
        $proposal->save();

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Filled in from :name.', ['name' => $package->name])]);

        return back();
    }

    /**
     * Write the text sections with AI. The draft comes back as flash data so
     * nothing the agency typed is overwritten until they choose to use it.
     */
    public function write(Request $request, Proposal $proposal, ProposalWriter $writer): RedirectResponse
    {
        [$user, $workspace] = $this->workspaceContext($request, 'edit');
        $this->ensureBelongs($proposal, $workspace);
        $this->ensureEditable($proposal);

        $data = $request->validate(['extra' => ['nullable', 'string', 'max:500']]);

        Inertia::flash('proposalDraft', $writer->write($proposal, $user, (string) ($data['extra'] ?? '')));

        return back();
    }

    /**
     * Email the business a link to the proposal, or note that the link was
     * shared another way (WhatsApp, the agency's own email).
     */
    public function send(Request $request, Proposal $proposal, ProposalPdf $pdf): RedirectResponse
    {
        [$user, $workspace] = $this->workspaceContext($request, 'edit');
        $this->ensureBelongs($proposal, $workspace);

        $data = $request->validate([
            'via' => ['required', Rule::in(['email', 'link'])],
            'message' => ['nullable', 'string', 'max:5000'],
        ]);

        if (! in_array($proposal->currentStatus(), [ProposalStatus::Draft, ProposalStatus::Sent, ProposalStatus::Viewed, ProposalStatus::Expired], true)) {
            throw ValidationException::withMessages(['via' => __('This proposal has already been answered.')]);
        }

        if ($proposal->currentStatus() === ProposalStatus::Expired) {
            throw ValidationException::withMessages(['via' => __('This proposal has expired. Set a new "valid until" date first.')]);
        }

        if (($proposal->items ?? []) === []) {
            throw ValidationException::withMessages(['via' => __('Add at least one priced item first.')]);
        }

        if ($data['via'] === 'email') {
            if (! $proposal->recipient_email) {
                throw ValidationException::withMessages(['via' => __('Add the recipient\'s email address first.')]);
            }

            $agency = $workspace->brandName();
            $message = trim((string) ($data['message'] ?? '')) ?: __("Hi :name,\n\nThank you for your time. Here is our proposal for your virtual tour. You can read it, and accept it, from the link below.\n\nBest regards,\n:sender", [
                'name' => $proposal->recipient_name ?: __('there'),
                'sender' => "{$user->name}, {$agency}",
            ]);

            try {
                Mail::to($proposal->recipient_email, $proposal->recipient_name)->send(new ProposalMail(
                    agencyName: $agency,
                    replyToEmail: $user->email,
                    replyToName: "{$user->name} ({$agency})",
                    emailSubject: $proposal->title,
                    messageBody: $message,
                    proposalUrl: $proposal->publicUrl(),
                    accentColor: $workspace->brand()['primary_color'],
                    pdf: $pdf->render($proposal),
                    pdfName: $pdf->filename($proposal),
                ));
            } catch (Throwable $exception) {
                report($exception);

                throw ValidationException::withMessages(['via' => __('The email could not be sent. Please check the address and try again.')]);
            }
        }

        $this->tracker->sent($proposal, $user, $data['via']);

        if ($data['via'] === 'email') {
            Inertia::flash('toast', ['type' => 'success', 'message' => __('Proposal emailed to :email.', ['email' => $proposal->recipient_email])]);
        }

        return back();
    }

    /**
     * Download the proposal as a PDF.
     */
    public function pdf(Request $request, Proposal $proposal, ProposalPdf $pdf): HttpResponse
    {
        [, $workspace] = $this->workspaceContext($request);
        $this->ensureBelongs($proposal, $workspace);

        return response($pdf->render($proposal), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="'.$pdf->filename($proposal).'"',
        ]);
    }

    public function destroy(Request $request, Proposal $proposal): RedirectResponse
    {
        [$user, $workspace] = $this->workspaceContext($request, 'edit');
        $this->ensureBelongs($proposal, $workspace);

        $proposal->delete();
        $this->activity->log($workspace->id, $user, 'proposal.deleted', "Deleted the proposal \"{$proposal->title}\"");
        Inertia::flash('toast', ['type' => 'success', 'message' => __('Proposal deleted.')]);

        return to_route('proposals.index');
    }

    /**
     * The agency's name, logo and colour for the document header.
     *
     * @return array{name: string, logo_url: string|null, color: string|null, email: string|null, phone: string|null, website: string|null}
     */
    public static function agency(Workspace $workspace): array
    {
        $brand = $workspace->brand();
        $profile = $workspace->agencyProfile();
        $logo = $brand['logo_asset_id']
            ? MediaAsset::where('workspace_id', $workspace->id)->where('ulid', $brand['logo_asset_id'])->first()
            : null;

        return [
            'name' => $workspace->brandName(),
            'logo_url' => $logo?->secure_url,
            'color' => $brand['primary_color'],
            'email' => $profile['email'],
            'phone' => $profile['phone'],
            'website' => $brand['website'],
        ];
    }

    protected function ensureBelongs(Proposal $proposal, Workspace $workspace): void
    {
        abort_unless($proposal->workspace_id === $workspace->id, 404);
    }

    /**
     * Answered proposals are a record of what the business agreed to.
     */
    protected function ensureEditable(Proposal $proposal): void
    {
        if (in_array($proposal->status, [ProposalStatus::Accepted, ProposalStatus::Declined], true)) {
            throw ValidationException::withMessages(['title' => __('This proposal has been answered and can no longer be changed. Start a new one instead.')]);
        }
    }

    protected function findPackage(Workspace $workspace, ?string $ulid): ?ServicePackage
    {
        return $ulid ? ServicePackage::where('workspace_id', $workspace->id)->where('ulid', $ulid)->firstOrFail() : null;
    }

    /**
     * @param  array<int, mixed>  $lines
     * @return list<string>
     */
    protected function lines(array $lines): array
    {
        return array_values(array_filter(array_map(fn (mixed $line): string => trim((string) $line), $lines), fn (string $line): bool => $line !== ''));
    }
}
