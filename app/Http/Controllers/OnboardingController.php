<?php

namespace App\Http\Controllers;

use App\Enums\AgencyMarket;
use App\Enums\AssetType;
use App\Enums\WorkspaceMode;
use App\Models\MediaAsset;
use App\Models\User;
use App\Models\Workspace;
use App\Services\ActivityLogger;
use App\Services\Agency\SiteAddress;
use App\Services\Agency\WebsiteContent;
use App\Services\Domains\BrandPresenter;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The "Launch your virtual tour agency" wizard. New workspaces start here;
 * owners and admins can come back to change their agency details.
 */
class OnboardingController extends Controller
{
    public function __construct(
        protected ActivityLogger $activity,
        protected SiteAddress $address,
        protected WebsiteContent $content,
    ) {}

    public function show(Request $request): Response
    {
        [, $workspace] = $this->context($request);
        $brand = $workspace->brand();
        $logo = $brand['logo_asset_id'] ? MediaAsset::where('workspace_id', $workspace->id)->where('ulid', $brand['logo_asset_id'])->first() : null;

        return Inertia::render('onboarding/Index', [
            'agency' => [
                'name' => $workspace->name,
                'logo' => $logo ? ['id' => $logo->ulid, 'thumbnail_url' => $logo->thumbnail_url] : null,
                'primary_color' => $brand['primary_color'],
                'website' => $brand['website'],
                ...$workspace->agencyProfile(),
            ],
            'firstRun' => $workspace->needsOnboarding(),
            'markets' => AgencyMarket::options(),
            'currencies' => config('agency.currencies'),
            'assetTypes' => AssetType::options(),
        ]);
    }

    /**
     * Save the agency and publish its public page.
     */
    public function store(Request $request): RedirectResponse
    {
        [$user, $workspace] = $this->context($request);
        $colour = ['nullable', 'string', 'regex:/^#[0-9a-fA-F]{6}$/'];

        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'tagline' => ['nullable', 'string', 'max:160'],
            'logo_asset_id' => ['nullable', 'string', Rule::exists(MediaAsset::class, 'ulid')
                ->where('workspace_id', $workspace->id)
                ->where('cloudinary_resource_type', 'image')],
            'primary_color' => $colour,
            'secondary_color' => $colour,
            'accent_color' => $colour,
            'markets' => ['required', 'array', 'min:1'],
            'markets.*' => [Rule::enum(AgencyMarket::class)],
            'country' => ['required', 'string', 'max:80'],
            'city' => ['nullable', 'string', 'max:80'],
            'service_areas' => ['nullable', 'string', 'max:255'],
            'currency' => ['required', Rule::in(config('agency.currencies'))],
            'email' => ['nullable', 'email', 'max:255'],
            'phone' => ['nullable', 'string', 'max:40'],
            'whatsapp' => ['nullable', 'string', 'max:40'],
            'website' => ['nullable', 'string', 'max:255', 'url:http,https'],
        ], [
            'markets.required' => __('Pick at least one kind of business you want to sell to.'),
        ]);

        $wasNew = $workspace->needsOnboarding();
        $blank = fn (?string $value): ?string => $value === null || trim($value) === '' ? null : trim($value);

        $workspace->forceFill([
            'name' => trim($data['name']),
            'mode' => WorkspaceMode::Agency,
            'branding' => array_replace($workspace->brand(), [
                'logo_asset_id' => $data['logo_asset_id'] ?? null,
                'primary_color' => $data['primary_color'] ?? null,
                'website' => $blank($data['website'] ?? null),
            ]),
            'agency_profile' => [
                'tagline' => $blank($data['tagline'] ?? null),
                'secondary_color' => $data['secondary_color'] ?? null,
                'accent_color' => $data['accent_color'] ?? null,
                'markets' => array_values(array_unique($data['markets'])),
                'country' => trim($data['country']),
                'city' => $blank($data['city'] ?? null),
                'service_areas' => $blank($data['service_areas'] ?? null),
                'currency' => $data['currency'],
                'email' => $blank($data['email'] ?? null),
                'phone' => $blank($data['phone'] ?? null),
                'whatsapp' => $blank($data['whatsapp'] ?? null),
            ],
            'onboarded_at' => $workspace->onboarded_at ?? now(),
        ]);

        if ($wasNew) {
            $workspace->forceFill([
                'channel_enabled' => true,
                'channel_slug' => $workspace->channel_slug ?? $this->address->uniqueFor($workspace),
            ]);
        }

        $workspace->save();
        app(BrandPresenter::class)->forget($workspace->id);

        if ($wasNew) {
            // The agency website starts live, written from the details just given.
            $this->content->for($workspace)->forceFill(['published_at' => now()])->save();
        }

        $this->activity->log($workspace->id, $user, $wasNew ? 'workspace.agency_launched' : 'workspace.agency_updated', $wasNew ? "Launched the agency {$workspace->name}" : 'Updated the agency details', $workspace);

        Inertia::flash('toast', ['type' => 'success', 'message' => $wasNew ? __('Your agency is live.') : __('Agency details saved.')]);

        return to_route('dashboard');
    }

    /**
     * "I just want to create tours": skip the agency setup.
     */
    public function creator(Request $request): RedirectResponse
    {
        [$user, $workspace] = $this->context($request);

        $workspace->forceFill(['mode' => WorkspaceMode::Creator, 'onboarded_at' => $workspace->onboarded_at ?? now()])->save();
        $this->activity->log($workspace->id, $user, 'workspace.creator_mode', 'Chose to just create tours');

        return to_route('dashboard');
    }

    /**
     * @return array{0: User, 1: Workspace}
     */
    protected function context(Request $request): array
    {
        /** @var User $user */
        $user = $request->user();
        $workspace = Workspace::findOrFail($user->current_workspace_id);
        abort_unless((bool) $user->roleIn($workspace)?->canManage(), 403);

        return [$user, $workspace];
    }
}
