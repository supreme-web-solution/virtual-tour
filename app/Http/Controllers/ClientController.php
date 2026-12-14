<?php

namespace App\Http\Controllers;

use App\Enums\AgencyMarket;
use App\Enums\OutreachChannel;
use App\Http\Controllers\Concerns\ResolvesCurrentWorkspace;
use App\Http\Resources\PropertyResource;
use App\Models\Client;
use App\Models\CrmActivity;
use App\Models\Project;
use App\Models\Property;
use App\Models\Workspace;
use App\Services\ActivityLogger;
use App\Services\Agency\CrmTimeline;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The businesses the agency works for, and the properties (with their tours)
 * that belong to each.
 */
class ClientController extends Controller
{
    use ResolvesCurrentWorkspace;

    public function __construct(protected ActivityLogger $activity) {}

    public function index(Request $request): Response
    {
        [, $workspace, $role] = $this->workspaceContext($request);
        $search = mb_substr(trim($request->string('search')->toString()), 0, 100);
        $like = '%'.addcslashes($search, '%_\\').'%';

        $clients = Client::where('workspace_id', $workspace->id)
            ->when($search !== '', fn (Builder $query) => $query->where(fn (Builder $inner) => $inner
                ->where('name', 'like', $like)->orWhere('contact_name', 'like', $like)->orWhere('email', 'like', $like)))
            ->withCount(['properties', 'properties as tours_count' => fn (Builder $query) => $query->join('virtual_tours', 'virtual_tours.property_id', '=', 'properties.id')])
            ->orderBy('name')
            ->paginate(24)
            ->withQueryString()
            ->through(fn (Client $client): array => [
                ...$this->present($client),
                'properties_count' => (int) $client->getAttribute('properties_count'),
                'tours_count' => (int) $client->getAttribute('tours_count'),
            ]);

        return Inertia::render('clients/Index', [
            'clients' => $clients,
            'search' => $search,
            'categories' => AgencyMarket::options(),
            'canEdit' => $role->canEdit(),
        ]);
    }

    public function show(Request $request, Client $client, CrmTimeline $timeline): Response
    {
        [$user, $workspace, $role] = $this->workspaceContext($request);
        $this->ensureBelongs($client, $workspace);

        return Inertia::render('clients/Show', [
            'client' => [
                ...$this->present($client),
                'won_from' => $client->prospect ? ['id' => $client->prospect->ulid, 'created_at' => $client->prospect->created_at?->toIso8601String()] : null,
            ],
            'properties' => $client->properties()->with('coverAsset')->withCount('mediaAssets')->latest()->get()
                ->map(fn (Property $property): array => PropertyResource::make($property)->resolve($request)),
            'unassignedProperties' => Property::where('workspace_id', $workspace->id)->whereNull('client_id')->orderBy('name')->limit(200)->get(['ulid', 'name'])
                ->map(fn (Property $property): array => ['value' => $property->ulid, 'label' => $property->name]),
            'activities' => $timeline->for($client)->limit(200)->get()->map(fn (CrmActivity $activity): array => $activity->present($user)),
            'channels' => OutreachChannel::options(),
            'categories' => AgencyMarket::options(),
            'portal' => ['url' => $client->portalUrl(), 'viewed_at' => $client->portal_viewed_at?->toIso8601String()],
            'projects' => $client->projects()->latest()->limit(50)->get()
                ->map(fn (Project $project): array => ['id' => $project->ulid, 'title' => $project->title, 'status' => $project->status->value, 'status_label' => $project->status->label()]),
            'canEdit' => $role->canEdit(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        [$user, $workspace] = $this->workspaceContext($request, 'edit');

        $client = new Client($this->validated($request));
        $client->workspace_id = $workspace->id;
        $client->save();

        $this->activity->log($workspace->id, $user, 'client.created', "Added the client {$client->name}", $client);
        Inertia::flash('toast', ['type' => 'success', 'message' => __('Client added.')]);

        return to_route('clients.show', $client);
    }

    public function update(Request $request, Client $client): RedirectResponse
    {
        [, $workspace] = $this->workspaceContext($request, 'edit');
        $this->ensureBelongs($client, $workspace);

        $client->update($this->validated($request));
        Inertia::flash('toast', ['type' => 'success', 'message' => __('Client saved.')]);

        return back();
    }

    public function destroy(Request $request, Client $client): RedirectResponse
    {
        [$user, $workspace] = $this->workspaceContext($request, 'manage');
        $this->ensureBelongs($client, $workspace);

        $client->delete();

        $this->activity->log($workspace->id, $user, 'client.deleted', "Deleted the client {$client->name}");
        Inertia::flash('toast', ['type' => 'success', 'message' => __('Client deleted. Their properties and tours are kept.')]);

        return to_route('clients.index');
    }

    /**
     * Link existing properties to the client, or unlink one.
     */
    public function properties(Request $request, Client $client): RedirectResponse
    {
        [, $workspace] = $this->workspaceContext($request, 'edit');
        $this->ensureBelongs($client, $workspace);

        $data = $request->validate([
            'attach' => ['array', 'max:200'],
            'attach.*' => ['string', Rule::exists('properties', 'ulid')->where('workspace_id', $workspace->id)],
            'detach' => ['nullable', 'string', Rule::exists('properties', 'ulid')->where('client_id', $client->id)],
        ]);

        if ($data['attach'] ?? []) {
            Property::where('workspace_id', $workspace->id)->whereIn('ulid', $data['attach'])->update(['client_id' => $client->id]);
        }

        if ($data['detach'] ?? null) {
            Property::where('client_id', $client->id)->where('ulid', $data['detach'])->update(['client_id' => null]);
        }

        return back();
    }

    /**
     * @return array<string, mixed>
     */
    protected function validated(Request $request): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:160'],
            'category' => ['nullable', Rule::enum(AgencyMarket::class)],
            'contact_name' => ['nullable', 'string', 'max:120'],
            'email' => ['nullable', 'email', 'max:255'],
            'phone' => ['nullable', 'string', 'max:40'],
            'website' => ['nullable', 'string', 'max:255', 'url:http,https'],
            'address' => ['nullable', 'string', 'max:255'],
            'city' => ['nullable', 'string', 'max:80'],
            'country' => ['nullable', 'string', 'max:80'],
            'notes' => ['nullable', 'string', 'max:5000'],
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    protected function present(Client $client): array
    {
        return [
            'id' => $client->ulid,
            'name' => $client->name,
            'category' => $client->category,
            'category_label' => $client->category ? AgencyMarket::tryFrom($client->category)?->label() : null,
            'contact_name' => $client->contact_name,
            'email' => $client->email,
            'phone' => $client->phone,
            'website' => $client->website,
            'address' => $client->address,
            'city' => $client->city,
            'country' => $client->country,
            'notes' => $client->notes,
            'created_at' => $client->created_at?->toIso8601String(),
        ];
    }

    protected function ensureBelongs(Client $client, Workspace $workspace): void
    {
        abort_unless($client->workspace_id === $workspace->id, 404);
    }
}
