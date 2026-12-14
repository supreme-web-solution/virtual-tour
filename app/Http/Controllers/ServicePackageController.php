<?php

namespace App\Http\Controllers;

use App\Enums\PackageBilling;
use App\Http\Controllers\Concerns\ResolvesCurrentWorkspace;
use App\Models\ServicePackage;
use App\Models\Workspace;
use App\Services\ActivityLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The agency's services and prices. Active packages appear on its website.
 */
class ServicePackageController extends Controller
{
    use ResolvesCurrentWorkspace;

    public const MAX_PACKAGES = 12;

    public function __construct(protected ActivityLogger $activity) {}

    public function index(Request $request): Response
    {
        [, $workspace, $role] = $this->workspaceContext($request);

        return Inertia::render('packages/Index', [
            'packages' => $workspace->servicePackages()->orderBy('position')->oldest()->get()
                ->map(fn (ServicePackage $package): array => $package->toCard()),
            'currency' => $workspace->agencyProfile()['currency'],
            'currencies' => config('agency.currencies'),
            'billingOptions' => PackageBilling::options(),
            'limit' => self::MAX_PACKAGES,
            'canManage' => $role->canManage(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        [$user, $workspace] = $this->workspaceContext($request, 'manage');
        abort_if($workspace->servicePackages()->count() >= self::MAX_PACKAGES, 422, __('You can have up to :count packages.', ['count' => self::MAX_PACKAGES]));

        $package = new ServicePackage($this->validated($request));
        $package->workspace_id = $workspace->id;
        $package->position = (int) $workspace->servicePackages()->max('position') + 1;
        $package->save();

        $this->activity->log($workspace->id, $user, 'package.created', "Added the package {$package->name}", $package);
        Inertia::flash('toast', ['type' => 'success', 'message' => __('Package added.')]);

        return back();
    }

    public function update(Request $request, ServicePackage $package): RedirectResponse
    {
        [$user, $workspace] = $this->workspaceContext($request, 'manage');
        $this->ensureBelongs($package, $workspace);

        $package->update($this->validated($request));

        $this->activity->log($workspace->id, $user, 'package.updated', "Updated the package {$package->name}", $package);
        Inertia::flash('toast', ['type' => 'success', 'message' => __('Package saved.')]);

        return back();
    }

    /**
     * Move a package one place up or down.
     */
    public function move(Request $request, ServicePackage $package): RedirectResponse
    {
        [, $workspace] = $this->workspaceContext($request, 'manage');
        $this->ensureBelongs($package, $workspace);
        $direction = $request->validate(['direction' => ['required', Rule::in(['up', 'down'])]])['direction'];

        $ordered = $workspace->servicePackages()->orderBy('position')->oldest()->get()->values();
        $index = $ordered->search(fn (ServicePackage $item) => $item->is($package));
        $swapWith = $direction === 'up' ? $index - 1 : $index + 1;

        if ($index !== false && $ordered->has($swapWith)) {
            $ordered = $ordered->replace([$index => $ordered[$swapWith], $swapWith => $package]);
        }

        $ordered->each(fn (ServicePackage $item, int $position) => $item->forceFill(['position' => $position])->saveQuietly());

        return back();
    }

    public function destroy(Request $request, ServicePackage $package): RedirectResponse
    {
        [$user, $workspace] = $this->workspaceContext($request, 'manage');
        $this->ensureBelongs($package, $workspace);

        $package->delete();

        $this->activity->log($workspace->id, $user, 'package.deleted', "Deleted the package {$package->name}");
        Inertia::flash('toast', ['type' => 'success', 'message' => __('Package deleted.')]);

        return back();
    }

    /**
     * @return array<string, mixed>
     */
    protected function validated(Request $request): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:80'],
            'description' => ['nullable', 'string', 'max:500'],
            'price' => ['required', 'numeric', 'min:0', 'max:10000000'],
            'currency' => ['required', Rule::in(config('agency.currencies'))],
            'billing' => ['required', Rule::enum(PackageBilling::class)],
            'scenes' => ['nullable', 'integer', 'min:1', 'max:1000'],
            'includes_hotspots' => ['required', 'boolean'],
            'includes_floor_plan' => ['required', 'boolean'],
            'includes_branding' => ['required', 'boolean'],
            'delivery_days' => ['nullable', 'integer', 'min:1', 'max:365'],
            'hosting_months' => ['nullable', 'integer', 'min:1', 'max:120'],
            'add_ons' => ['present', 'array', 'max:8'],
            'add_ons.*.name' => ['required', 'string', 'max:80'],
            'add_ons.*.price' => ['required', 'numeric', 'min:0', 'max:10000000'],
            'is_featured' => ['required', 'boolean'],
            'is_active' => ['required', 'boolean'],
        ]);

        $data['price_cents'] = (int) round($data['price'] * 100);
        $data['add_ons'] = array_map(fn (array $addOn): array => [
            'name' => trim($addOn['name']),
            'price_cents' => (int) round($addOn['price'] * 100),
        ], $data['add_ons']);
        unset($data['price']);

        return $data;
    }

    protected function ensureBelongs(ServicePackage $package, Workspace $workspace): void
    {
        abort_unless($package->workspace_id === $workspace->id, 404);
    }
}
