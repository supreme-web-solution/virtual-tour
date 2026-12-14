<?php

namespace App\Http\Middleware;

use App\Enums\WorkspaceRole;
use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Sends the owner of a workspace that hasn't been set up yet to the agency
 * setup wizard. Other members, and anything that isn't a page view, pass.
 */
class EnsureWorkspaceOnboarded
{
    /**
     * Handle an incoming request.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (
            $request->isMethod('GET')
            && ! $request->expectsJson()
            && $user instanceof User
            && $user->currentWorkspace?->needsOnboarding()
            && $user->roleIn($user->currentWorkspace) === WorkspaceRole::Owner
            && ! $request->routeIs('onboarding.*')
        ) {
            return to_route('onboarding.show');
        }

        return $next($request);
    }
}
