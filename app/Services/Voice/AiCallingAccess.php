<?php

namespace App\Services\Voice;

use App\Models\User;
use App\Models\Workspace;

/**
 * Who sees AI Calling. Admins can switch it off for everyone, or for single
 * workspaces.
 */
class AiCallingAccess
{
    /** The platform-wide switch. */
    public function enabled(): bool
    {
        return (bool) config('ai_calling.enabled');
    }

    public function allows(?User $user, ?Workspace $workspace = null): bool
    {
        if (! $this->enabled() || $user === null) {
            return false;
        }

        return $workspace === null || $this->workspaceAllowed($workspace);
    }

    /** Whether calls may be placed for a workspace, used by background work that has no signed-in user. */
    public function workspaceAllowed(Workspace $workspace): bool
    {
        return $this->enabled() && ! $workspace->ai_calling_disabled;
    }
}
