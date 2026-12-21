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
use App\Models\Workspace;
use App\Services\Domains\BrandPresenter;
use App\Services\Domains\ChannelPresenter;
use App\Services\Domains\PublicUrl;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Crypt;

/**
 * Everything an agency website page needs: brand, profile, content and the
 * agency's published tours. Shared by the public site and the editor preview.
 */
class WebsitePresenter
{
    public const PORTFOLIO_LIMIT = 24;

    public function __construct(
        protected WebsiteContent $content,
        protected BrandPresenter $brands,
        protected ChannelPresenter $channel,
        protected MediaStorage $storage,
        protected PublicUrl $urls,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function site(AgencyWebsite $website, ?string $base = null): array
    {
        $workspace = $website->workspace;
        $content = $this->content->resolve($website);
        $profile = $workspace->agencyProfile();
        $brand = $this->brands->forWorkspace($workspace);
        $every = $this->channel->page($workspace, Request::create('/'))['tours'];
        $tours = $every->take(self::PORTFOLIO_LIMIT)->values();
        $byId = $this->featurable($workspace)->keyBy('id');
        $pickedIds = array_values(array_filter((array) $content['featured']['tour_ids'], 'is_string'));
        $chosen = collect($pickedIds)->map(fn (string $id): ?array => $byId->get($id))->filter()->take(WebsiteContent::MAX_FEATURED)->values();

        $pages = $this->pages($website, $content, count($tours), $workspace->servicePackages()->where('is_active', true)->exists(), count($profile['markets']) > 0);
        $base ??= '/'.$workspace->channel_slug;

        return [
            'template' => $website->template->value,
            'font' => $website->font,
            'content' => $content,
            'pages' => collect($pages)->map(fn (string $key): array => [
                'key' => $key,
                'label' => WebsiteDesign::PAGES[$key]['label'],
                'href' => rtrim($base, '/').(WebsiteDesign::PAGES[$key]['slug'] === '' ? '' : '/'.WebsiteDesign::PAGES[$key]['slug']) ?: '/',
            ])->values()->all(),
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
            // The tours the agency picked to feature; the newest ones when none are picked.
            'featured_tours' => ($chosen->isNotEmpty() ? $chosen : $every->take(WebsiteContent::MAX_FEATURED))->values(),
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
    public function page(AgencyWebsite $website, string $pageKey = 'home', ?string $base = null): array
    {
        return [
            'site' => $site = $this->site($website, $base),
            'page' => $pageKey,
            'siteName' => $site['brand']['name'],
            'enquiryUrl' => route('agency.site.enquiries', $website->workspace->channel_slug, false),
            'formToken' => Crypt::encryptString((string) now()->getTimestamp()),
        ];
    }

    /**
     * @return array{title: string, description: string, image: string|null}
     */
    public function seo(AgencyWebsite $website, string $pageKey = 'home'): array
    {
        $site = $this->site($website);
        $pageTitle = $pageKey === 'home' ? null : WebsiteDesign::PAGES[$pageKey]['label'];

        return [
            'title' => $pageTitle !== null
                ? $pageTitle.' · '.$site['brand']['name']
                : ($site['content']['seo']['title'] ?: $site['brand']['name'].' · '.$site['content']['hero']['headline']),
            'description' => str($site['content']['seo']['description'] ?: $site['content']['hero']['subheadline'])->limit(160)->toString(),
            'image' => $site['banner_url'] ?? $site['brand']['logo_url'],
        ];
    }

    /**
     * The tours an agency can feature: its published public tours, newest first.
     *
     * @return array<int, array{id: string, title: string, cover_url: string|null, scenes_count: int}>
     */
    public function tourOptions(AgencyWebsite $website): array
    {
        return $this->featurable($website->workspace)
            ->map(fn (array $tour): array => ['id' => $tour['id'], 'title' => $tour['title'], 'cover_url' => $tour['cover_url'], 'scenes_count' => $tour['scenes_count'], 'visibility' => $tour['visibility']])
            ->values()
            ->all();
    }

    /**
     * Published tours a visitor can open, public or by link only. The agency
     * chooses these on purpose, so unlisted ones may be featured even though
     * the gallery lists public tours only.
     *
     * @return Collection<int, array{id: string, title: string, description: string|null, location: string|null, cover_url: string|null, scenes_count: int, views: int, url: string, visibility: string}>
     */
    protected function featurable(Workspace $workspace): Collection
    {
        return VirtualTour::where('workspace_id', $workspace->id)
            ->where('status', TourStatus::Published)
            ->whereIn('visibility', [TourVisibility::Public, TourVisibility::Unlisted])
            ->with(['coverAsset', 'scenes.mediaAsset', 'property:id,name,city,country'])
            ->withCount('scenes')
            ->latest('published_at')
            ->limit(60)
            ->get()
            ->map(fn (VirtualTour $tour): array => [
                'id' => $tour->public_id,
                'title' => $tour->title,
                'description' => $tour->description,
                'location' => $tour->property?->locationLabel(),
                'cover_url' => $tour->coverAsset->thumbnail_url ?? $tour->scenes->first()?->mediaAsset->thumbnail_url,
                'scenes_count' => (int) $tour->getAttribute('scenes_count'),
                'views' => 0,
                'url' => $this->urls->tour($tour),
                'visibility' => $tour->visibility->value,
            ])
            ->values();
    }

    /**
     * The pages that have something to show, home first. A page with all its
     * sections switched off, or with nothing to list, is left out of the menu.
     *
     * @param  array<string, mixed>  $content
     * @return list<string>
     */
    public function pages(AgencyWebsite $website, array $content, int $tours, bool $hasPackages, bool $hasMarkets): array
    {
        $pages = ['home'];

        $show = [
            'services' => $content['services']['enabled'] || ($content['industries']['enabled'] && $hasMarkets) || $content['process']['enabled'] || $content['faq']['enabled'],
            'gallery' => $content['portfolio']['enabled'] && $tours > 0,
            'pricing' => $content['pricing']['enabled'] && $hasPackages,
            'about' => $content['about']['enabled'] || ($content['testimonials']['enabled'] && $content['testimonials']['items'] !== []),
            'contact' => $content['booking']['enabled'] || $content['contact']['enabled'],
        ];

        foreach ($show as $key => $visible) {
            if ($visible) {
                $pages[] = $key;
            }
        }

        return $pages;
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
