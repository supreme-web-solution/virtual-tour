<?php

namespace App\Http\Controllers;

use App\Enums\ProjectStatus;
use App\Http\Controllers\Concerns\ResolvesCurrentWorkspace;
use App\Mail\ClientMail;
use App\Models\Client;
use App\Models\Project;
use App\Models\ProjectMessage;
use App\Models\Property;
use App\Models\VirtualTour;
use App\Models\Workspace;
use App\Services\ActivityLogger;
use App\Services\Agency\ProjectFlow;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Throwable;

/**
 * The agency's client projects: status, who is doing it, the tour, what has
 * to be delivered and the conversation with the client.
 */
class ProjectController extends Controller
{
    use ResolvesCurrentWorkspace;

    public function __construct(protected ActivityLogger $activity, protected ProjectFlow $flow) {}

    public function index(Request $request): Response
    {
        [, $workspace, $role] = $this->workspaceContext($request);
        $status = ProjectStatus::tryFrom((string) $request->query('status'));

        $projects = Project::where('workspace_id', $workspace->id)
            ->with(['client:id,ulid,name', 'assignee:id,name'])
            ->latest()
            ->limit(300)
            ->get();

        return Inertia::render('projects/Index', [
            'projects' => $projects
                ->filter(fn (Project $project): bool => $status === null || $project->status === $status)
                ->values()
                ->map(fn (Project $project): array => [
                    'id' => $project->ulid,
                    'title' => $project->title,
                    'client' => $project->client->name,
                    'status' => $project->status->value,
                    'approved' => $project->approved_at !== null,
                    'assignee' => $project->assignee?->name,
                    'due_date' => $project->due_date?->toDateString(),
                    'updated_at' => $project->updated_at?->toIso8601String(),
                ]),
            'counts' => collect(ProjectStatus::cases())->mapWithKeys(fn (ProjectStatus $case): array => [
                $case->value => $projects->where('status', $case)->count(),
            ]),
            'statuses' => ProjectStatus::options(),
            'filters' => ['status' => $status?->value],
            'clients' => Client::where('workspace_id', $workspace->id)->orderBy('name')->limit(500)->get(['ulid', 'name'])
                ->map(fn (Client $client): array => ['value' => $client->ulid, 'label' => $client->name]),
            'canEdit' => $role->canEdit(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        [$user, $workspace] = $this->workspaceContext($request, 'edit');

        $data = $request->validate([
            'client' => ['required', 'string'],
            'title' => ['required', 'string', 'max:160'],
        ]);
        $client = Client::where('workspace_id', $workspace->id)->where('ulid', $data['client'])->firstOrFail();

        $project = new Project(['title' => $data['title'], 'assignee_id' => $user->id]);
        $project->forceFill(['workspace_id' => $workspace->id, 'client_id' => $client->id])->save();

        $this->activity->log($workspace->id, $user, 'project.created', "Started the project \"{$project->title}\"", $project);

        return to_route('projects.show', $project);
    }

    public function show(Request $request, Project $project): Response
    {
        [, $workspace, $role] = $this->workspaceContext($request);
        $this->ensureBelongs($project, $workspace);
        $project->load(['client', 'property.tours' => fn ($query) => $query->withCount('scenes')->latest(), 'proposal:id,ulid,title']);

        return Inertia::render('projects/Show', [
            'project' => [
                'id' => $project->ulid,
                'title' => $project->title,
                'status' => $project->status->value,
                'due_date' => $project->due_date?->toDateString(),
                'assignee_id' => $project->assignee_id ? (string) $project->assignee_id : '',
                'property' => $project->property?->ulid,
                'property_name' => $project->property?->name,
                'deliverables' => $project->deliverables ?? [],
                'notes' => $project->notes,
                'review_requested_at' => $project->review_requested_at?->toIso8601String(),
                'approved_at' => $project->approved_at?->toIso8601String(),
                'approved_by' => $project->approved_by,
                'delivered_at' => $project->delivered_at?->toIso8601String(),
                'proposal' => $project->proposal ? ['id' => $project->proposal->ulid, 'title' => $project->proposal->title] : null,
            ],
            'client' => [
                'id' => $project->client->ulid,
                'name' => $project->client->name,
                'email' => $project->client->email,
                'portal_url' => $project->client->portalUrl(),
                'portal_viewed_at' => $project->client->portal_viewed_at?->toIso8601String(),
            ],
            'tours' => $project->property?->tours->map(fn (VirtualTour $tour): array => [
                'id' => $tour->ulid,
                'title' => $tour->title,
                'status' => $tour->status->value,
                'scenes' => (int) $tour->getAttribute('scenes_count'),
            ])->values() ?? [],
            'messages' => $project->messages()->oldest('id')->limit(200)->get()->map(fn (ProjectMessage $message): array => $message->present()),
            'statuses' => ProjectStatus::options(),
            'members' => $this->memberOptions($workspace),
            // The client's properties, plus those not linked to any client yet.
            'properties' => Property::where('workspace_id', $workspace->id)
                ->where(fn ($query) => $query->where('client_id', $project->client_id)->orWhereNull('client_id'))
                ->orderBy('name')->limit(300)->get(['ulid', 'name'])
                ->map(fn (Property $property): array => ['value' => $property->ulid, 'label' => $property->name]),
            'canEdit' => $role->canEdit(),
        ]);
    }

    public function update(Request $request, Project $project): RedirectResponse
    {
        [, $workspace] = $this->workspaceContext($request, 'edit');
        $this->ensureBelongs($project, $workspace);

        $data = $request->validate([
            'title' => ['required', 'string', 'max:160'],
            'assignee_id' => ['nullable', 'integer', Rule::exists('workspace_members', 'user_id')->where('workspace_id', $workspace->id)],
            'property' => ['nullable', 'string'],
            'due_date' => ['nullable', 'date'],
            'notes' => ['nullable', 'string', 'max:5000'],
            'deliverables' => ['array', 'max:30'],
            'deliverables.*.label' => ['required', 'string', 'max:200'],
            'deliverables.*.url' => ['nullable', 'url:http,https', 'max:2000'],
            'deliverables.*.done' => ['boolean'],
        ]);

        $property = null;

        if (filled($data['property'] ?? null)) {
            $property = Property::where('workspace_id', $workspace->id)->where('ulid', $data['property'])
                ->where(fn ($query) => $query->where('client_id', $project->client_id)->orWhereNull('client_id'))
                ->first();

            if ($property === null) {
                throw ValidationException::withMessages(['property' => __('Choose one of this client\'s properties.')]);
            }

            if ($property->client_id === null) {
                $property->forceFill(['client_id' => $project->client_id])->save();
            }
        }

        $project->update([
            'title' => $data['title'],
            'assignee_id' => $data['assignee_id'] ?? null,
            'property_id' => $property?->id,
            'due_date' => $data['due_date'] ?? null,
            'notes' => $data['notes'] ?? null,
            'deliverables' => array_map(fn (array $item): array => [
                'label' => trim($item['label']),
                'url' => $item['url'] ?? null,
                'done' => (bool) ($item['done'] ?? false),
            ], array_values($data['deliverables'] ?? [])),
        ]);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Project saved.')]);

        return back();
    }

    public function status(Request $request, Project $project): RedirectResponse
    {
        [$user, $workspace] = $this->workspaceContext($request, 'edit');
        $this->ensureBelongs($project, $workspace);

        $data = $request->validate(['status' => ['required', Rule::enum(ProjectStatus::class)]]);
        $status = ProjectStatus::from($data['status']);

        $this->flow->changeStatus($project, $status);
        $this->activity->log($workspace->id, $user, 'project.status', "Moved \"{$project->title}\" to {$status->label()}", $project);

        return back();
    }

    /**
     * Ask the client to look at the tour and approve it, by email or with a
     * link the agency shares itself.
     */
    public function requestReview(Request $request, Project $project): RedirectResponse
    {
        [$user, $workspace] = $this->workspaceContext($request, 'edit');
        $this->ensureBelongs($project, $workspace);

        $data = $request->validate([
            'via' => ['required', Rule::in(['email', 'link'])],
            'message' => ['nullable', 'string', 'max:5000'],
        ]);

        $hasTour = $project->property !== null && $project->property->tours()->whereHas('scenes')->exists();

        if (! $hasTour) {
            throw ValidationException::withMessages(['via' => __('Choose a property with a tour that has at least one scene first.')]);
        }

        $client = $project->client;

        if ($data['via'] === 'email' && ! $client->email) {
            throw ValidationException::withMessages(['via' => __('Add an email address for this client first.')]);
        }

        $client->ensurePortal();

        if ($data['via'] === 'email') {
            $message = trim((string) ($data['message'] ?? '')) ?: __("Hi :name,\n\nYour virtual tour is ready for you to look at. Open the link below to view it, then approve it or tell us what to change.\n\nBest regards,\n:sender", [
                'name' => $client->contact_name ?: $client->name,
                'sender' => "{$user->name}, {$workspace->brandName()}",
            ]);
            $this->send($client, ClientMail::compose($workspace, $user, __('Ready for your review: :title', ['title' => $project->title]), $message, (string) $client->portalUrl(), __('Review your tour')));
        }

        $this->flow->requestReview($project);
        $this->activity->log($workspace->id, $user, 'project.review_requested', "Asked {$client->name} to review \"{$project->title}\"", $project);

        if ($data['via'] === 'email') {
            Inertia::flash('toast', ['type' => 'success', 'message' => __('Review request sent to :email.', ['email' => $client->email])]);
        }

        return back();
    }

    public function message(Request $request, Project $project): RedirectResponse
    {
        [$user, $workspace] = $this->workspaceContext($request, 'edit');
        $this->ensureBelongs($project, $workspace);

        $data = $request->validate(['body' => ['required', 'string', 'max:3000']]);
        $this->flow->reply($project, $user, $data['body']);

        return back();
    }

    public function destroy(Request $request, Project $project): RedirectResponse
    {
        [$user, $workspace] = $this->workspaceContext($request, 'edit');
        $this->ensureBelongs($project, $workspace);

        $project->delete();
        $this->activity->log($workspace->id, $user, 'project.deleted', "Deleted the project \"{$project->title}\"");
        Inertia::flash('toast', ['type' => 'success', 'message' => __('Project deleted.')]);

        return to_route('projects.index');
    }

    protected function send(Client $client, ClientMail $mail): void
    {
        try {
            Mail::to($client->email, $client->contact_name ?: $client->name)->send($mail);
        } catch (Throwable $exception) {
            report($exception);

            throw ValidationException::withMessages(['via' => __('The email could not be sent. Please check the address and try again.')]);
        }
    }

    protected function ensureBelongs(Project $project, Workspace $workspace): void
    {
        abort_unless($project->workspace_id === $workspace->id, 404);
    }
}
