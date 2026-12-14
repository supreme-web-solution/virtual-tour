<?php

namespace App\Http\Controllers;

use App\Enums\HostingStatus;
use App\Enums\InvoiceStatus;
use App\Enums\ProjectStatus;
use App\Models\Client;
use App\Models\HostingSubscription;
use App\Models\Invoice;
use App\Models\Project;
use App\Models\ProjectMessage;
use App\Models\VirtualTour;
use App\Services\Agency\PortalTours;
use App\Services\Agency\ProjectFlow;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as HttpResponse;

/**
 * A client's private page, reached by their link: their projects and tours,
 * approving or asking for changes, messaging the agency and asking for new
 * work. Everything is looked up through the one client the link belongs to.
 */
class PortalController extends Controller
{
    public function __construct(protected ProjectFlow $flow, protected PortalTours $tours) {}

    public function show(Request $request, string $token): Response
    {
        $client = $this->client($token);
        $isTeam = $this->isTeam($request, $client);

        if (! $isTeam) {
            $client->forceFill(['portal_viewed_at' => now()])->saveQuietly();
        }

        $tours = $this->tours->for($client);

        $projects = $client->projects()
            ->with(['messages' => fn ($query) => $query->oldest('id')])
            ->latest()
            ->limit(50)
            ->get()
            ->map(fn (Project $project): array => [
                'id' => $project->ulid,
                'title' => $project->title,
                'status' => $project->status->value,
                'status_label' => $project->status->clientLabel(),
                'due_date' => $project->due_date?->toDateString(),
                'approved_at' => $project->approved_at?->toIso8601String(),
                'can_review' => $project->status === ProjectStatus::ClientReview && $project->approved_at === null,
                // Download links appear once the work is finished.
                'deliverables' => array_map(fn (array $item): array => [
                    'label' => $item['label'],
                    'done' => $item['done'],
                    'url' => $project->status->isFinished() ? ($item['url'] ?? null) : null,
                ], $project->deliverables ?? []),
                'tours' => $project->property_id === null ? [] : $tours->where('property_id', $project->property_id)->values()->all(),
                'messages' => $project->messages->map(fn (ProjectMessage $message): array => $message->present())->values()->all(),
            ]);

        return Inertia::render('public/Portal', [
            'agency' => ProposalController::agency($client->workspace),
            'client' => ['name' => $client->name, 'contact_name' => $client->contact_name],
            'projects' => $projects,
            'tours' => $tours->where('live', true)->values(),
            'invoices' => Invoice::where('client_id', $client->id)->where('status', '!=', InvoiceStatus::Void)->latest('id')->limit(50)->get()
                ->map(fn (Invoice $invoice): array => $invoice->toRow()),
            'hosting' => HostingSubscription::where('client_id', $client->id)->where('status', '!=', HostingStatus::Cancelled)->orderBy('next_renewal_on')->get()
                ->map(fn (HostingSubscription $item): array => $item->toRow()),
            'token' => $token,
            'preview' => $isTeam,
        ]);
    }

    public function approve(Request $request, string $token, string $project): RedirectResponse
    {
        $client = $this->client($token);
        $record = $this->reviewable($client, $project);
        $data = $request->validate(['name' => ['required', 'string', 'max:120']]);

        $this->flow->approve($record, trim($data['name']));

        return back();
    }

    public function changes(Request $request, string $token, string $project): RedirectResponse
    {
        $client = $this->client($token);
        $record = $this->reviewable($client, $project);
        $data = $request->validate(['body' => ['required', 'string', 'max:3000']]);

        $this->flow->requestChanges($record, $client->contact_name ?: $client->name, trim($data['body']));

        return back();
    }

    public function message(Request $request, string $token, string $project): RedirectResponse
    {
        $client = $this->client($token);
        $record = $this->project($client, $project);
        $data = $request->validate(['body' => ['required', 'string', 'max:3000']]);

        $this->flow->clientComment($record, $client->contact_name ?: $client->name, trim($data['body']));

        return back();
    }

    public function newProject(Request $request, string $token): RedirectResponse
    {
        $client = $this->client($token);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'details' => ['required', 'string', 'max:3000'],
        ]);

        $this->flow->requestProject($client, trim($data['name']), trim($data['details']));
        Inertia::flash('requestSent', true);

        return back();
    }

    /**
     * Preview a tour that has been shared with the client, published or not.
     */
    public function tour(Request $request, string $token, VirtualTour $tour, PublicTourController $viewer): HttpResponse
    {
        $client = $this->client($token);
        abort_unless($this->tours->canPreview($client, $tour), 404);

        return $viewer->clientPreview($request, $tour);
    }

    protected function client(string $token): Client
    {
        return Client::where('portal_token', $token)->with('workspace')->firstOrFail();
    }

    protected function project(Client $client, string $ulid): Project
    {
        return $client->projects()->where('ulid', $ulid)->firstOrFail();
    }

    protected function reviewable(Client $client, string $ulid): Project
    {
        $project = $this->project($client, $ulid);

        if ($project->status !== ProjectStatus::ClientReview || $project->approved_at !== null) {
            throw ValidationException::withMessages(['name' => __('This project is not waiting for your review.')]);
        }

        return $project;
    }

    protected function isTeam(Request $request, Client $client): bool
    {
        return $request->user()?->roleIn($client->workspace_id) !== null;
    }
}
