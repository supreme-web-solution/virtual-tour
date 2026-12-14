<?php

namespace App\Http\Controllers;

use App\Actions\Workspaces\CreateWorkspace;
use App\Enums\WorkspaceRole;
use App\Jobs\Media\DeleteStoredMedia;
use App\Models\MediaAsset;
use App\Models\User;
use App\Models\Workspace;
use App\Services\ActivityLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

/**
 * A user can run several workspaces (agencies) side by side: create new
 * ones and delete ones they own. Leaving is handled by TeamController.
 */
class WorkspaceController extends Controller
{
    public function __construct(protected ActivityLogger $activity) {}

    public function store(Request $request, CreateWorkspace $createWorkspace): RedirectResponse
    {
        $user = $this->user($request);
        $validated = $request->validate(['name' => ['required', 'string', 'max:120']]);
        $limit = (int) config('workspaces.max_owned');

        if (Workspace::where('owner_id', $user->id)->count() >= $limit) {
            throw ValidationException::withMessages(['name' => __('You can own up to :count workspaces.', ['count' => $limit])]);
        }

        $workspace = $createWorkspace->handle($user, trim($validated['name']));
        $this->activity->log($workspace->id, $user, 'workspace.created', "Created the workspace {$workspace->name}", $workspace);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Workspace :name created.', ['name' => $workspace->name])]);

        return to_route('dashboard');
    }

    /**
     * Owners delete a workspace with everything in it. The personal workspace
     * stays, and a workspace on a paid plan must be moved to the free plan first.
     */
    public function destroy(Request $request, Workspace $workspace): RedirectResponse
    {
        $user = $this->user($request);
        abort_unless($user->roleIn($workspace) === WorkspaceRole::Owner, 403);

        $request->validate(['name' => ['required', 'string']]);

        if ($request->string('name')->trim()->toString() !== $workspace->name) {
            throw ValidationException::withMessages(['name' => __('Type the workspace name exactly to confirm.')]);
        }

        if ($workspace->is_personal) {
            throw ValidationException::withMessages(['name' => __('Your personal workspace can’t be deleted.')]);
        }

        if ((int) $workspace->currentSubscription?->plan?->price_monthly > 0) {
            throw ValidationException::withMessages(['name' => __('Move this workspace to the free plan before deleting it.')]);
        }

        $files = MediaAsset::where('workspace_id', $workspace->id)->get(['cloudinary_public_id', 'cloudinary_resource_type']);

        DB::transaction(fn () => $workspace->delete());

        foreach ($files as $file) {
            DeleteStoredMedia::dispatch($file->cloudinary_public_id, $file->cloudinary_resource_type);
        }

        $user->flushWorkspaceRoles();
        $this->switchAway($user, $workspace);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Workspace :name deleted.', ['name' => $workspace->name])]);

        return to_route('dashboard');
    }

    /**
     * Move the user to another of their workspaces when they lose this one.
     */
    protected function switchAway(User $user, Workspace $workspace): void
    {
        if ($user->current_workspace_id !== $workspace->id && $user->current_workspace_id !== null) {
            return;
        }

        $next = $user->workspaces()->where('workspaces.id', '!=', $workspace->id)->oldest('workspace_members.created_at')->first();

        if ($next !== null) {
            $user->switchWorkspace($next);
        }
    }

    protected function user(Request $request): User
    {
        /** @var User */
        return $request->user();
    }
}
