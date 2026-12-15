<?php

namespace App\Http\Middleware;

use App\Models\Workspace;
use App\Services\Voice\AiCallingAccess;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Guards every AI Calling screen. Calling can be switched off for the whole
 * platform or for one workspace. Everyone in the workspace may look; only
 * editors and above may change things.
 */
class EnsureAiCallingAvailable
{
    public function __construct(private readonly AiCallingAccess $access) {}

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        $workspace = $user?->current_workspace_id ? Workspace::query()->find($user->current_workspace_id) : null;

        abort_unless($user !== null && $workspace !== null && $this->access->allows($user, $workspace), 404);

        $role = $user->roleIn($workspace);

        abort_unless($role !== null && ($request->isMethodSafe() || $role->canEdit()), 403);

        // Controllers ask for the workspace by name.
        $route = $request->route();
        if ($route !== null) {
            // Controller arguments are passed in order, so the workspace goes first.
            $route->parameters = ['currentWorkspace' => $workspace] + $route->parameters();
        }

        return $next($request);
    }
}
