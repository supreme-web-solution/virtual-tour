<?php

namespace App\Http\Controllers\Concerns;

use App\Enums\WorkspaceRole;
use App\Models\User;
use App\Models\Workspace;
use Illuminate\Http\Request;

/**
 * The signed-in user, their current workspace and their role in it, with
 * a check on what that role may do.
 */
trait ResolvesCurrentWorkspace
{
    /**
     * @param  'view'|'edit'|'manage'  $ability
     * @return array{0: User, 1: Workspace, 2: WorkspaceRole}
     */
    protected function workspaceContext(Request $request, string $ability = 'view'): array
    {
        /** @var User $user */
        $user = $request->user();
        $workspace = Workspace::findOrFail($user->current_workspace_id);
        $role = $user->roleIn($workspace);

        abort_unless(match ($ability) {
            'manage' => (bool) $role?->canManage(),
            'edit' => (bool) $role?->canEdit(),
            default => $role !== null,
        }, 403);

        /** @var WorkspaceRole $role */
        return [$user, $workspace, $role];
    }

    /**
     * The workspace members, as select options.
     *
     * @return array<int, array{value: string, label: string}>
     */
    protected function memberOptions(Workspace $workspace): array
    {
        return $workspace->members()->orderBy('name')->get(['users.id', 'users.name'])
            ->map(fn (User $member): array => ['value' => (string) $member->id, 'label' => $member->name])->values()->all();
    }
}
