<?php

namespace App\Services\Agency;

use App\Enums\WebsiteTemplate;

/**
 * Everything about how an agency website is laid out, apart from its words:
 * the pages, the layouts each section can take, the navigation and the footer.
 * A template picks a good mix of these; each one can be changed afterwards.
 */
class WebsiteDesign
{
    /**
     * The pages of a site. The home page has no slug. Sections follow the
     * agency's own order within the page they belong to.
     *
     * @var array<string, array{label: string, slug: string, sections: list<string>}>
     */
    public const PAGES = [
        'home' => ['label' => 'Home', 'slug' => '', 'sections' => ['featured']],
        'services' => ['label' => 'Services', 'slug' => 'services', 'sections' => ['services', 'industries', 'process', 'faq']],
        'gallery' => ['label' => 'Gallery', 'slug' => 'gallery', 'sections' => ['portfolio']],
        'pricing' => ['label' => 'Pricing', 'slug' => 'pricing', 'sections' => ['pricing']],
        'about' => ['label' => 'About', 'slug' => 'about', 'sections' => ['about', 'testimonials']],
        'contact' => ['label' => 'Contact', 'slug' => 'contact', 'sections' => ['booking', 'contact']],
    ];

    /**
     * Sections whose layout can change, with a plain name for each choice.
     *
     * @var array<string, array{label: string, default: string, variants: array<string, string>}>
     */
    public const SECTIONS = [
        'hero' => ['label' => 'Banner', 'default' => 'immersive', 'variants' => [
            'immersive' => 'Full photo with the headline on it',
            'split' => 'Headline beside a framed photo',
            'centered' => 'Centered headline above a wide photo',
            'showcase' => 'Headline with a tour preview and highlights',
        ]],
        'featured' => ['label' => 'Featured tours', 'default' => 'cards', 'variants' => [
            'cards' => 'Three cards',
            'spotlight' => 'One large tour and two beside it',
        ]],
        'services' => ['label' => 'Services', 'default' => 'cards', 'variants' => [
            'cards' => 'Cards',
            'rows' => 'Numbered rows',
            'tiles' => 'Coloured tiles',
            'spotlight' => 'One big service, the rest smaller',
        ]],
        'industries' => ['label' => 'Industries', 'default' => 'cards', 'variants' => [
            'cards' => 'Cards with a short pitch',
            'chips' => 'Simple chips',
            'strip' => 'Wide strip',
        ]],
        'process' => ['label' => 'How it works', 'default' => 'steps', 'variants' => [
            'steps' => 'Numbered steps in a row',
            'timeline' => 'Vertical timeline',
            'cards' => 'Step cards',
        ]],
        'portfolio' => ['label' => 'Gallery', 'default' => 'grid', 'variants' => [
            'grid' => 'Even grid',
            'feature' => 'First tour large, the rest below',
            'carousel' => 'Swipeable strip',
        ]],
        'pricing' => ['label' => 'Pricing', 'default' => 'cards', 'variants' => [
            'cards' => 'Cards',
            'list' => 'Simple list',
        ]],
        'about' => ['label' => 'About', 'default' => 'split', 'variants' => [
            'split' => 'Words beside a colour panel',
            'centered' => 'Centered and narrow',
            'band' => 'Full colour band',
        ]],
        'testimonials' => ['label' => 'Testimonials', 'default' => 'cards', 'variants' => [
            'cards' => 'Cards',
            'spotlight' => 'One large quote at a time',
        ]],
        'faq' => ['label' => 'Questions', 'default' => 'accordion', 'variants' => [
            'accordion' => 'Open and close',
            'columns' => 'Two columns, all open',
        ]],
        'booking' => ['label' => 'Book a tour', 'default' => 'split', 'variants' => [
            'split' => 'Words beside the form',
            'card' => 'Centered card',
        ]],
        'contact' => ['label' => 'Contact', 'default' => 'split', 'variants' => [
            'split' => 'Details beside the form',
            'stacked' => 'Details above the form',
        ]],
        'cta' => ['label' => 'Closing banner', 'default' => 'solid', 'variants' => [
            'solid' => 'Brand colour',
            'photo' => 'Over a photo',
            'split' => 'Text with a button panel',
            'minimal' => 'Slim and quiet',
        ]],
    ];

    public const NAV_LAYOUTS = ['left' => 'Logo left, links beside it', 'center' => 'Logo in the middle', 'split' => 'Logo left, links centered'];

    public const NAV_STYLES = ['underline' => 'Underline', 'pill' => 'Pill', 'dot' => 'Dot', 'bar' => 'Bar above'];

    public const FOOTERS = [
        'columns' => 'Brand, pages and contact in columns',
        'centered' => 'Centered brand with links',
        'minimal' => 'One slim row',
        'cta' => 'Big call to action on top',
    ];

    /**
     * The design a template starts with.
     *
     * @return array{nav: array<string, mixed>, footer: array{variant: string}, variants: array<string, string>}
     */
    public function recommended(WebsiteTemplate $template): array
    {
        $variants = array_map(fn (array $section): string => $section['default'], self::SECTIONS);

        [$nav, $footer, $changes] = match ($template) {
            WebsiteTemplate::Modern => [['layout' => 'left', 'style' => 'underline', 'sticky' => true, 'overlay' => false, 'button' => true], 'columns', []],
            WebsiteTemplate::Classic => [['layout' => 'center', 'style' => 'underline', 'sticky' => true, 'overlay' => false, 'button' => false], 'centered', ['hero' => 'split', 'featured' => 'spotlight', 'services' => 'rows', 'about' => 'centered', 'portfolio' => 'feature', 'testimonials' => 'spotlight', 'cta' => 'minimal']],
            WebsiteTemplate::Bold => [['layout' => 'left', 'style' => 'bar', 'sticky' => true, 'overlay' => true, 'button' => true], 'cta', ['hero' => 'immersive', 'services' => 'spotlight', 'process' => 'cards', 'about' => 'band', 'cta' => 'photo']],
            WebsiteTemplate::Midnight => [['layout' => 'split', 'style' => 'dot', 'sticky' => true, 'overlay' => true, 'button' => true], 'columns', ['hero' => 'showcase', 'featured' => 'spotlight', 'services' => 'tiles', 'process' => 'timeline', 'portfolio' => 'carousel', 'testimonials' => 'spotlight', 'cta' => 'split']],
            WebsiteTemplate::Fresh => [['layout' => 'left', 'style' => 'pill', 'sticky' => true, 'overlay' => false, 'button' => true], 'centered', ['hero' => 'centered', 'services' => 'tiles', 'industries' => 'chips', 'process' => 'steps', 'about' => 'split', 'booking' => 'card', 'cta' => 'solid']],
            WebsiteTemplate::Studio => [['layout' => 'center', 'style' => 'dot', 'sticky' => false, 'overlay' => false, 'button' => false], 'minimal', ['hero' => 'split', 'services' => 'rows', 'industries' => 'strip', 'portfolio' => 'feature', 'pricing' => 'list', 'about' => 'centered', 'faq' => 'columns', 'cta' => 'minimal']],
        };

        return ['nav' => $nav, 'footer' => ['variant' => $footer], 'variants' => [...$variants, ...$changes]];
    }

    /**
     * What was saved, with anything missing or no longer offered replaced by the template's choice.
     *
     * @param  array<string, mixed>  $saved
     * @return array{nav: array<string, mixed>, footer: array{variant: string}, variants: array<string, string>}
     */
    public function resolve(array $saved, WebsiteTemplate $template): array
    {
        $base = $this->recommended($template);

        $variants = [];

        foreach (self::SECTIONS as $section => $definition) {
            $value = $saved['variants'][$section] ?? null;
            $variants[$section] = is_string($value) && array_key_exists($value, $definition['variants']) ? $value : $base['variants'][$section];
        }

        $nav = (array) ($saved['nav'] ?? []);
        $layout = $nav['layout'] ?? null;
        $style = $nav['style'] ?? null;
        $footer = $saved['footer']['variant'] ?? null;

        return [
            'nav' => [
                'layout' => is_string($layout) && array_key_exists($layout, self::NAV_LAYOUTS) ? $layout : $base['nav']['layout'],
                'style' => is_string($style) && array_key_exists($style, self::NAV_STYLES) ? $style : $base['nav']['style'],
                'sticky' => is_bool($nav['sticky'] ?? null) ? $nav['sticky'] : $base['nav']['sticky'],
                'overlay' => is_bool($nav['overlay'] ?? null) ? $nav['overlay'] : $base['nav']['overlay'],
                'button' => is_bool($nav['button'] ?? null) ? $nav['button'] : $base['nav']['button'],
            ],
            'footer' => ['variant' => is_string($footer) && array_key_exists($footer, self::FOOTERS) ? $footer : $base['footer']['variant']],
            'variants' => $variants,
        ];
    }

    /**
     * The page a section belongs to.
     */
    public static function pageOf(string $section): ?string
    {
        foreach (self::PAGES as $key => $page) {
            if (in_array($section, $page['sections'], true)) {
                return $key;
            }
        }

        return null;
    }

    /**
     * The page whose address ends in this slug, if there is one.
     */
    public static function pageForSlug(?string $slug): ?string
    {
        foreach (self::PAGES as $key => $page) {
            if ($page['slug'] === (string) $slug) {
                return $key;
            }
        }

        return null;
    }

    /**
     * What the editor needs to offer the choices.
     *
     * @return array<string, mixed>
     */
    public static function catalog(): array
    {
        return [
            'sections' => array_map(fn (array $section): array => [
                'label' => $section['label'],
                'variants' => collect($section['variants'])->map(fn (string $label, string $value): array => ['value' => $value, 'label' => $label])->values()->all(),
            ], self::SECTIONS),
            'nav' => [
                'layouts' => collect(self::NAV_LAYOUTS)->map(fn (string $label, string $value): array => ['value' => $value, 'label' => $label])->values()->all(),
                'styles' => collect(self::NAV_STYLES)->map(fn (string $label, string $value): array => ['value' => $value, 'label' => $label])->values()->all(),
            ],
            'footers' => collect(self::FOOTERS)->map(fn (string $label, string $value): array => ['value' => $value, 'label' => $label])->values()->all(),
            'recommended' => collect(WebsiteTemplate::cases())->mapWithKeys(fn (WebsiteTemplate $template): array => [$template->value => app(self::class)->recommended($template)])->all(),
        ];
    }
}
