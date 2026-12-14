<?php

namespace App\Services\Agency;

use App\Contracts\Media\MediaStorage;
use App\Enums\AgencyMarket;
use App\Enums\TourStatus;
use App\Enums\TourVisibility;
use App\Models\AgencyWebsite;
use App\Models\MediaAsset;
use App\Models\ServicePackage;
use App\Models\VirtualTour;
use App\Services\Domains\BrandPresenter;
use App\Services\Domains\ChannelPresenter;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;

/**
 * Everything an agency website page needs: brand, profile, content and the
 * agency's published tours. Shared by the public site and the editor preview.
 */
class WebsitePresenter
{
    public const PORTFOLIO_LIMIT = 9;

    public function __construct(
        protected WebsiteContent $content,
        protected BrandPresenter $brands,
        protected ChannelPresenter $channel,
        protected MediaStorage $storage,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function site(AgencyWebsite $website): array
    {
        $workspace = $website->workspace;
        $content = $this->content->resolve($website);
        $profile = $workspace->agencyProfile();
        $brand = $this->brands->forWorkspace($workspace);
        $tours = $this->channel->page($workspace, Request::create('/'))['tours']->take(self::PORTFOLIO_LIMIT)->values();

        return [
            'template' => $website->template->value,
            'font' => $website->font,
            'content' => $content,
            'banner_url' => $this->bannerUrl($website, $content['hero']['banner_asset_id']),
            'brand' => [
                'name' => $brand['name'],
                'logo_url' => $brand['logo_url'],
                'primary_color' => $brand['primary_color'] ?: '#2563eb',
                'secondary_color' => $profile['secondary_color'] ?: '#0f172a',
                'accent_color' => $profile['accent_color'] ?: '#10b981',
                'white_label' => $brand['white_label'],
                'site_name' => $brand['site_name'],
            ],
            'contact' => [
                'email' => $profile['email'],
                'phone' => $profile['phone'],
                'whatsapp' => $profile['whatsapp'],
                'location' => implode(', ', array_filter([$profile['city'], $profile['country']])) ?: null,
                'service_areas' => $profile['service_areas'],
            ],
            'markets' => collect($profile['markets'])
                ->map(fn (string $value) => AgencyMarket::tryFrom($value))
                ->filter()
                ->map(fn (AgencyMarket $market): array => ['value' => $market->value, 'label' => $market->label(), 'pitch' => $market->pitch()])
                ->values(),
            'tours' => $tours,
            'packages' => $workspace->servicePackages()->where('is_active', true)->orderBy('position')->oldest()->get()
                ->map(fn (ServicePackage $package): array => $package->toCard())->values(),
            'gallery_url' => $workspace->channel_enabled && $workspace->channel_slug ? route('channel.show', $workspace->channel_slug) : null,
        ];
    }

    /**
     * The public page props, with what the enquiry forms need.
     *
     * @return array<string, mixed>
     */
    public function page(AgencyWebsite $website): array
    {
        return [
            'site' => $site = $this->site($website),
            'siteName' => $site['brand']['name'],
            'enquiryUrl' => route('agency.site.enquiries', $website->workspace->channel_slug, false),
            'formToken' => Crypt::encryptString((string) now()->getTimestamp()),
        ];
    }

    /**
     * @return array{title: string, description: string, image: string|null}
     */
    public function seo(AgencyWebsite $website): array
    {
        $site = $this->site($website);

        return [
            'title' => $site['content']['seo']['title'] ?: $site['brand']['name'].' · '.$site['content']['hero']['headline'],
            'description' => str($site['content']['seo']['description'] ?: $site['content']['hero']['subheadline'])->limit(160)->toString(),
            'image' => $site['banner_url'] ?? $site['brand']['logo_url'],
        ];
    }

    /**
     * The chosen banner, or the cover of the agency's latest public tour.
     */
    protected function bannerUrl(AgencyWebsite $website, ?string $assetId): ?string
    {
        $asset = $assetId
            ? MediaAsset::where('workspace_id', $website->workspace_id)->where('ulid', $assetId)->first()
            : VirtualTour::where('workspace_id', $website->workspace_id)
                ->where('status', TourStatus::Published)
                ->where('visibility', TourVisibility::Public)
                ->whereNotNull('cover_asset_id')
                ->latest('published_at')
                ->first()?->coverAsset;

        return $asset ? $this->storage->scaledImageUrl($asset->cloudinary_public_id, 1920) : null;
    }
}
