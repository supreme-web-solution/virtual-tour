<?php

namespace App\Http\Middleware;

use App\Support\ProviderConfiguration;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * The phone 360° camera does not exist while it is switched off.
 */
class EnsureCameraCaptureEnabled
{
    public function __construct(protected ProviderConfiguration $providers) {}

    public function handle(Request $request, Closure $next): Response
    {
        abort_unless($this->providers->camera360(), 404);

        return $next($request);
    }
}
