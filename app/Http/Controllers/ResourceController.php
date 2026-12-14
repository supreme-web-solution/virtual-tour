<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\ResolvesCurrentWorkspace;
use App\Models\AgencyResource;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The agency's resource centre: read, adapt, copy and download.
 */
class ResourceController extends Controller
{
    use ResolvesCurrentWorkspace;

    public function __invoke(Request $request): Response
    {
        [, $workspace] = $this->workspaceContext($request);
        $agency = $workspace->brandName();

        return Inertia::render('resources/Index', [
            'categories' => AgencyResource::CATEGORIES,
            'resources' => AgencyResource::where('is_published', true)->orderBy('position')->orderBy('id')->get()
                ->map(fn (AgencyResource $resource): array => [
                    'id' => $resource->id,
                    'category' => $resource->category,
                    'title' => $resource->title,
                    'summary' => $resource->summary,
                    'body' => str_replace('{agency}', $agency, $resource->body),
                ]),
            'currency' => $workspace->agencyProfile()['currency'],
        ]);
    }
}
