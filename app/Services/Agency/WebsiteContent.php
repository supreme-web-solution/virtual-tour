<?php

namespace App\Services\Agency;

use App\Enums\AgencyMarket;
use App\Enums\WebsiteTemplate;
use App\Models\AgencyWebsite;
use App\Models\Workspace;

/**
 * The editable content of an agency website: sensible defaults written from
 * the agency's profile, merged with whatever the agency has changed.
 */
class WebsiteContent
{
    public const MAX_SERVICES = 6;

    public const MAX_TESTIMONIALS = 6;

    /**
     * Sections that can be hidden and reordered. The banner always comes first.
     *
     * @var list<string>
     */
    public const SECTIONS = ['services', 'industries', 'portfolio', 'pricing', 'about', 'testimonials', 'booking', 'contact'];

    public const SOCIALS = ['facebook', 'instagram', 'linkedin', 'youtube', 'tiktok', 'x'];

    /**
     * The workspace's website, created with default content the first time.
     */
    public function for(Workspace $workspace): AgencyWebsite
    {
        return $workspace->website()->firstOrCreate([], [
            'template' => WebsiteTemplate::Modern,
            'font' => 'sans',
            'content' => $this->defaults($workspace),
        ]);
    }

    /**
     * The website's content with every section and field present.
     *
     * @return array<string, mixed>
     */
    public function resolve(AgencyWebsite $website): array
    {
        $defaults = $this->defaults($website->workspace);
        $stored = $website->content ?? [];
        $content = [];

        foreach ($defaults as $section => $fields) {
            $saved = is_array($stored[$section] ?? null) ? $stored[$section] : [];
            $content[$section] = array_replace($fields, array_intersect_key($saved, $fields));
        }

        $content['layout']['order'] = $this->completeOrder((array) $content['layout']['order']);

        return $content;
    }

    /**
     * The saved section order with unknown sections dropped and any section
     * added since (like pricing) slotted in after the one it follows.
     *
     * @param  array<int, mixed>  $saved
     * @return list<string>
     */
    protected function completeOrder(array $saved): array
    {
        $order = array_values(array_unique(array_intersect($saved, self::SECTIONS)));

        foreach (self::SECTIONS as $index => $section) {
            if (in_array($section, $order, true)) {
                continue;
            }

            $previous = self::SECTIONS[$index - 1] ?? null;
            $at = $previous === null ? 0 : array_search($previous, $order, true);
            array_splice($order, $at === false ? count($order) : $at + 1, 0, [$section]);
        }

        return $order;
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    public function defaults(Workspace $workspace): array
    {
        $profile = $workspace->agencyProfile();
        $markets = array_values(array_filter(array_map(fn (string $value) => AgencyMarket::tryFrom($value), $profile['markets'])));
        $primary = $markets[0] ?? AgencyMarket::Other;
        $place = $profile['city'] ?: $profile['country'];
        $name = $workspace->brandName();

        return [
            'hero' => [
                'headline' => $primary->headline(),
                'subheadline' => $profile['tagline'] ?: ($place
                    ? "{$name} creates interactive 360° virtual tours for businesses in {$place}."
                    : "{$name} creates interactive 360° virtual tours that win customers."),
                'cta_label' => 'Book a virtual tour',
                'banner_asset_id' => null,
            ],
            'services' => [
                'enabled' => true,
                'title' => 'What we do',
                'intro' => 'Everything you need to show your space online, handled for you.',
                'items' => [
                    ['title' => '360° virtual tours', 'description' => 'We photograph your space and build an interactive walkthrough visitors can explore on any device.'],
                    ['title' => 'Hotspots and floor plans', 'description' => 'Clickable points, information and a floor plan so visitors always know where they are.'],
                    ['title' => 'Branded and embedded', 'description' => 'Your tour carries your brand and drops straight into your website, listings and social pages.'],
                    ['title' => 'Hosting and updates', 'description' => 'We keep your tour online, fast and up to date, so you never have to think about it.'],
                ],
            ],
            'industries' => [
                'enabled' => true,
                'title' => 'Who we work with',
                'intro' => 'Virtual tours that bring in customers for:',
            ],
            'portfolio' => [
                'enabled' => true,
                'title' => 'Our work',
                'intro' => 'Step inside some of the tours we have made.',
            ],
            'pricing' => [
                'enabled' => true,
                'title' => 'Packages and prices',
                'intro' => 'Clear prices, no surprises. Pick a package or ask us for a custom quote.',
            ],
            'about' => [
                'enabled' => true,
                'title' => "About {$name}",
                'body' => $place
                    ? "We are a virtual tour agency based in {$place}. We help businesses show their spaces online so customers can visit before they ever walk through the door."
                    : 'We are a virtual tour agency. We help businesses show their spaces online so customers can visit before they ever walk through the door.',
            ],
            'testimonials' => [
                'enabled' => false,
                'items' => [],
            ],
            'booking' => [
                'enabled' => true,
                'title' => 'Book a virtual tour shoot',
                'intro' => 'Tell us about your space and when suits you. We will confirm within one working day.',
            ],
            'contact' => [
                'enabled' => true,
                'title' => 'Get in touch',
                'intro' => 'Questions, prices or a custom project? Send us a message.',
            ],
            'layout' => [
                'order' => self::SECTIONS,
            ],
            'socials' => array_fill_keys(self::SOCIALS, null),
            'seo' => [
                'title' => null,
                'description' => null,
            ],
        ];
    }
}
