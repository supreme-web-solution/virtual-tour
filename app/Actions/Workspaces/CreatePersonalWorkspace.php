<?php

namespace App\Actions\Workspaces;

use App\Models\User;
use App\Models\Workspace;

class CreatePersonalWorkspace
{
    public function __construct(protected CreateWorkspace $createWorkspace) {}

    /**
     * Create the user's personal workspace, make them its owner and select it.
     */
    public function handle(User $user): Workspace
    {
        $firstName = trim(strtok($user->name, ' ') ?: $user->name);

        return $this->createWorkspace->handle($user, "{$firstName}'s Workspace", isPersonal: true);
    }
}
