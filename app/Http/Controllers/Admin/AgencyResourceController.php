<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AgencyResource;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class AgencyResourceController extends Controller
{
    public function index(): Response
    {
        return Inertia::render('admin/Resources', [
            'categories' => collect(AgencyResource::CATEGORIES)->map(fn (string $label, string $value): array => ['value' => $value, 'label' => $label])->values(),
            'resources' => AgencyResource::orderBy('position')->orderBy('id')->get(['id', 'category', 'title', 'summary', 'body', 'position', 'is_published']),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        AgencyResource::create($this->data($request));
        Inertia::flash('toast', ['type' => 'success', 'message' => __('Resource added.')]);

        return back();
    }

    public function update(Request $request, AgencyResource $resource): RedirectResponse
    {
        $resource->update($this->data($request));
        Inertia::flash('toast', ['type' => 'success', 'message' => __('Resource saved.')]);

        return back();
    }

    public function destroy(AgencyResource $resource): RedirectResponse
    {
        $resource->delete();
        Inertia::flash('toast', ['type' => 'success', 'message' => __('Resource deleted.')]);

        return back();
    }

    /**
     * @return array<string, mixed>
     */
    protected function data(Request $request): array
    {
        return $request->validate([
            'category' => ['required', Rule::in(array_keys(AgencyResource::CATEGORIES))],
            'title' => ['required', 'string', 'max:160'],
            'summary' => ['nullable', 'string', 'max:255'],
            'body' => ['required', 'string', 'max:20000'],
            'position' => ['required', 'integer', 'min:0', 'max:10000'],
            'is_published' => ['required', 'boolean'],
        ]);
    }
}
