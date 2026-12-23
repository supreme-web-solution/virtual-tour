<?php

namespace App\Http\Controllers;

use App\Enums\AgencyMarket;
use App\Enums\AssetType;
use App\Enums\WebsiteTemplate;
use App\Models\AgencyWebsite;
use App\Models\MediaAsset;
use App\Models\User;
use App\Models\WebsiteEnquiry;
use App\Models\Workspace;
use App\Services\ActivityLogger;
use App\Services\Agency\SiteAddress;
use App\Services\Agency\WebsiteContent;
use App\Services\Agency\WebsiteDesign;
use App\Services\Agency\WebsitePresenter;
use App\Services\Domains\DomainPanel;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The agency website editor: content, design, address and publishing, with
 * a live preview, plus the enquiries the site has received.
 */
class WebsiteController extends Controller
{
    public function __construct(
        protected WebsiteContent $content,
        protected WebsitePresenter $presenter,
        protected SiteAddress $address,
        protected ActivityLogger $activity,
        protected DomainPanel $domainPanel,
    ) {}

    public function edit(Request $request): Response
    {
        [, $workspace] = $this->context($request);
        $website = $this->content->for($workspace);
        $website->setRelation('workspace', $workspace);

        $customDomain = $this->domainPanel->for($workspace);
        $domain = $customDomain['domain'];
        $domainLive = $domain !== null && $domain['is_serving'] && ($domain['cloudflare'] === null || $domain['cloudflare']['https_live']);

        return Inertia::render('website/Index', [
            'website' => [
                // The site on the agency's own domain, once that domain is live.
                'domain_url' => $domainLive ? $domain['url'] : null,
                'template' => $website->template->value,
                'font' => $website->font,
                'content' => $this->content->resolve($website),
                'published' => $website->isPublished(),
                // A suggestion from the agency name until an address is saved.
                'address' => $workspace->channel_slug ?? $this->address->uniqueFor($workspace),
                'url' => $workspace->channel_slug ? route('agency.site', $workspace->channel_slug) : null,
                'base_url' => rtrim(url('/'), '/').'/',
            ],
            'preview' => $this->presenter->site($website),
            'templates' => WebsiteTemplate::options(),
            'fonts' => AgencyWebsite::FONTS,
            'markets' => AgencyMarket::options(),
            'customDomain' => $customDomain,
            'design' => WebsiteDesign::catalog(),
            'tourOptions' => $this->presenter->tourOptions($website),
            'pages' => collect(WebsiteDesign::PAGES)->map(fn (array $page, string $key): array => ['key' => $key, 'label' => $page['label'], 'sections' => $page['sections']])->values()->all(),
            'limits' => ['services' => WebsiteContent::MAX_SERVICES, 'testimonials' => WebsiteContent::MAX_TESTIMONIALS, 'process' => WebsiteContent::MAX_PROCESS, 'faq' => WebsiteContent::MAX_FAQ],
            'enquiries' => WebsiteEnquiry::where('workspace_id', $workspace->id)->latest()->limit(100)->get()
                ->map(fn (WebsiteEnquiry $enquiry): array => [
                    'id' => $enquiry->ulid,
                    'kind' => $enquiry->kind,
                    'name' => $enquiry->name,
                    'email' => $enquiry->email,
                    'phone' => $enquiry->phone,
                    'company' => $enquiry->company,
                    'business_type' => $enquiry->business_type ? AgencyMarket::tryFrom($enquiry->business_type)?->label() : null,
                    'location' => $enquiry->location,
                    'preferred_date' => $enquiry->preferred_date?->toDateString(),
                    'message' => $enquiry->message,
                    'read' => $enquiry->read_at !== null,
                    'created_at' => $enquiry->created_at?->toIso8601String(),
                ]),
            'tab' => in_array($request->query('tab'), ['enquiries'], true) ? 'enquiries' : 'editor',
            'assetTypes' => AssetType::options(),
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        [$user, $workspace] = $this->context($request);
        $website = $this->content->for($workspace);
        $text = fn (int $max, bool $required = false): array => [$required ? 'required' : 'nullable', 'string', "max:{$max}"];
        $toggle = ['required', 'boolean'];

        $data = $request->validate([
            'template' => ['required', Rule::enum(WebsiteTemplate::class)],
            'font' => ['required', Rule::in(AgencyWebsite::FONTS)],
            'address' => [
                'required', 'string', 'min:3', 'max:40', 'regex:/^'.SiteAddress::PATTERN.'$/',
                Rule::unique('workspaces', 'channel_slug')->ignore($workspace->id),
                $this->address->rule(),
            ],
            'content.hero.headline' => $text(120, true),
            'content.hero.subheadline' => $text(300),
            'content.hero.cta_label' => $text(40, true),
            'content.hero.banner_asset_id' => ['nullable', 'string', Rule::exists(MediaAsset::class, 'ulid')
                ->where('workspace_id', $workspace->id)
                ->where('cloudinary_resource_type', 'image')],
            'content.services.enabled' => $toggle,
            'content.services.title' => $text(80, true),
            'content.services.intro' => $text(300),
            'content.services.items' => ['present', 'array', 'max:'.WebsiteContent::MAX_SERVICES],
            'content.services.items.*.title' => $text(80, true),
            'content.services.items.*.description' => $text(300),
            'content.featured.enabled' => $toggle,
            'content.featured.title' => $text(80, true),
            'content.featured.intro' => $text(300),
            'content.featured.tour_ids' => ['sometimes', 'array', 'max:'.WebsiteContent::MAX_FEATURED],
            'content.featured.tour_ids.*' => ['string', 'max:40'],
            'content.process.enabled' => $toggle,
            'content.process.title' => $text(80, true),
            'content.process.intro' => $text(300),
            'content.process.items' => ['present', 'array', 'max:'.WebsiteContent::MAX_PROCESS],
            'content.process.items.*.title' => $text(80, true),
            'content.process.items.*.description' => $text(300),
            'content.faq.enabled' => $toggle,
            'content.faq.title' => $text(80, true),
            'content.faq.intro' => $text(300),
            'content.faq.items' => ['present', 'array', 'max:'.WebsiteContent::MAX_FAQ],
            'content.faq.items.*.title' => $text(160, true),
            'content.faq.items.*.description' => $text(600),
            'content.cta.enabled' => $toggle,
            'content.cta.title' => $text(100, true),
            'content.cta.body' => $text(300),
            'content.cta.button_label' => $text(40, true),
            'content.design' => ['sometimes', 'array'],
            'content.design.nav.layout' => ['sometimes', Rule::in(array_keys(WebsiteDesign::NAV_LAYOUTS))],
            'content.design.nav.style' => ['sometimes', Rule::in(array_keys(WebsiteDesign::NAV_STYLES))],
            'content.design.nav.sticky' => ['sometimes', 'boolean'],
            'content.design.nav.overlay' => ['sometimes', 'boolean'],
            'content.design.nav.button' => ['sometimes', 'boolean'],
            'content.design.footer.variant' => ['sometimes', Rule::in(array_keys(WebsiteDesign::FOOTERS))],
            ...collect(WebsiteDesign::SECTIONS)->mapWithKeys(fn (array $section, string $key): array => ["content.design.variants.{$key}" => ['sometimes', Rule::in(array_keys($section['variants']))]])->all(),
            'content.industries.enabled' => $toggle,
            'content.industries.title' => $text(80, true),
            'content.industries.intro' => $text(300),
            'content.portfolio.enabled' => $toggle,
            'content.portfolio.title' => $text(80, true),
            'content.portfolio.intro' => $text(300),
            'content.pricing.enabled' => $toggle,
            'content.pricing.title' => $text(80, true),
            'content.pricing.intro' => $text(300),
            'content.about.enabled' => $toggle,
            'content.about.title' => $text(80, true),
            'content.about.body' => $text(3000),
            'content.testimonials.enabled' => $toggle,
            'content.testimonials.items' => ['present', 'array', 'max:'.WebsiteContent::MAX_TESTIMONIALS],
            'content.testimonials.items.*.quote' => $text(500, true),
            'content.testimonials.items.*.author' => $text(80, true),
            'content.testimonials.items.*.role' => $text(80),
            'content.booking.enabled' => $toggle,
            'content.booking.title' => $text(80, true),
            'content.booking.intro' => $text(300),
            'content.contact.enabled' => $toggle,
            'content.contact.title' => $text(80, true),
            'content.contact.intro' => $text(300),
            'content.layout.order' => ['required', 'array'],
            'content.layout.order.*' => [Rule::in(WebsiteContent::SECTIONS)],
            ...collect(WebsiteContent::SOCIALS)->mapWithKeys(fn (string $network): array => ["content.socials.{$network}" => ['nullable', 'string', 'max:255', 'url:http,https']])->all(),
            'content.seo.title' => $text(70),
            'content.seo.description' => $text(160),
        ], [
            'address.regex' => __('Use lowercase letters, numbers and dashes only.'),
            'address.unique' => __('That address is taken. Try another one.'),
        ]);

        $website->fill([
            'template' => $data['template'],
            'font' => $data['font'],
            'content' => $data['content'],
        ])->save();
        $workspace->forceFill(['channel_slug' => $data['address']])->save();

        $this->activity->log($workspace->id, $user, 'website.updated', 'Updated the agency website');
        Inertia::flash('toast', ['type' => 'success', 'message' => __('Website saved.')]);

        return back();
    }

    public function publish(Request $request): RedirectResponse
    {
        [$user, $workspace] = $this->context($request);
        $website = $this->content->for($workspace);
        $publish = $request->validate(['published' => ['required', 'boolean']])['published'];

        if ($publish && ! $workspace->channel_slug) {
            $workspace->forceFill(['channel_slug' => $this->address->uniqueFor($workspace)])->save();
        }

        $website->forceFill(['published_at' => $publish ? ($website->published_at ?? now()) : null])->save();

        $this->activity->log($workspace->id, $user, $publish ? 'website.published' : 'website.unpublished', $publish ? 'Published the agency website' : 'Took the agency website offline');
        Inertia::flash('toast', ['type' => 'success', 'message' => $publish ? __('Your website is live.') : __('Your website is offline.')]);

        return back();
    }

    public function markEnquiryRead(Request $request, WebsiteEnquiry $enquiry): RedirectResponse
    {
        [, $workspace] = $this->context($request);
        abort_unless($enquiry->workspace_id === $workspace->id, 404);

        $enquiry->forceFill(['read_at' => $request->boolean('read', true) ? now() : null])->save();

        return back();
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
