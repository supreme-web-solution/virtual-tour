<script setup lang="ts">
import { computed, provide } from 'vue';
import type { Component } from 'vue';
import { siteKey } from '@/components/agency-site/context';
import type { SiteContext } from '@/components/agency-site/context';
import SiteAbout from '@/components/agency-site/SiteAbout.vue';
import SiteBooking from '@/components/agency-site/SiteBooking.vue';
import SiteContact from '@/components/agency-site/SiteContact.vue';
import SiteCta from '@/components/agency-site/SiteCta.vue';
import SiteFeatured from '@/components/agency-site/SiteFeatured.vue';
import SiteFaq from '@/components/agency-site/SiteFaq.vue';
import SiteFooter from '@/components/agency-site/SiteFooter.vue';
import SiteHero from '@/components/agency-site/SiteHero.vue';
import SiteIndustries from '@/components/agency-site/SiteIndustries.vue';
import SiteNav from '@/components/agency-site/SiteNav.vue';
import SitePageHeader from '@/components/agency-site/SitePageHeader.vue';
import SitePortfolio from '@/components/agency-site/SitePortfolio.vue';
import SitePricing from '@/components/agency-site/SitePricing.vue';
import SiteProcess from '@/components/agency-site/SiteProcess.vue';
import SiteServices from '@/components/agency-site/SiteServices.vue';
import SiteTestimonials from '@/components/agency-site/SiteTestimonials.vue';
import { fonts, themes } from '@/components/agency-site/theme';
import type {
    AgencySiteData,
    SitePageKey,
    SitePart,
    SiteSectionKey,
} from '@/components/agency-site/types';

/**
 * An agency website: a menu, one page at a time, and a footer. Laid out with
 * container queries, so the editor can preview it at desktop, tablet and phone
 * widths inside the app. In the editor, clicking a part selects it and clicking
 * the menu changes the page shown.
 */
const props = withDefaults(
    defineProps<{
        site: AgencySiteData;
        page?: SitePageKey;
        editing?: boolean;
        selected?: SitePart | null;
        enquiryUrl?: string | null;
        formToken?: string | null;
    }>(),
    {
        page: 'home',
        editing: false,
        selected: null,
        enquiryUrl: null,
        formToken: null,
    },
);

const emit = defineEmits<{
    select: [part: SitePart];
    page: [key: SitePageKey];
}>();

const content = computed(() => props.site.content);
const brand = computed(() => props.site.brand);
const theme = computed(() => themes[props.site.template] ?? themes.modern);

/** The sections that belong to each page, as on the server. */
const pageSections: Record<SitePageKey, SiteSectionKey[]> = {
    home: [
        'featured',
        'services',
        'process',
        'portfolio',
        'pricing',
        'about',
        'testimonials',
    ],
    services: ['services', 'industries', 'process', 'faq'],
    gallery: ['portfolio'],
    pricing: ['pricing'],
    about: ['about', 'testimonials'],
    contact: ['booking', 'contact'],
};

const pageLabels: Record<SitePageKey, string> = {
    home: 'Home',
    services: 'Services',
    gallery: 'Gallery',
    pricing: 'Pricing',
    about: 'About',
    contact: 'Contact',
};

const slugs: Record<SitePageKey, string> = {
    home: '',
    services: 'services',
    gallery: 'gallery',
    pricing: 'pricing',
    about: 'about',
    contact: 'contact',
};

/** Whether a section has something to show. In the editor, empty lists still show a placeholder. */
function isVisible(key: SiteSectionKey): boolean {
    const section = content.value[key];

    if (!section.enabled) {
        return false;
    }

    switch (key) {
        case 'testimonials':
            return content.value.testimonials.items.length > 0;
        case 'featured':
            return props.editing || props.site.featured_tours.length > 0;
        case 'portfolio':
            return props.editing || props.site.tours.length > 0;
        case 'pricing':
            return props.editing || props.site.packages.length > 0;
        case 'industries':
            return props.site.markets.length > 0;
        case 'process':
            return content.value.process.items.length > 0;
        case 'faq':
            return content.value.faq.items.length > 0;
        default:
            return true;
    }
}

const pageKeys = computed<SitePageKey[]>(() => {
    const keys: SitePageKey[] = ['home'];

    (['services', 'gallery', 'pricing', 'about', 'contact'] as const).forEach(
        (key) => {
            if (pageSections[key].some(isVisible)) {
                keys.push(key);
            }
        },
    );

    return keys;
});

const baseHref = computed(() => {
    const home =
        props.site.pages.find((page) => page.key === 'home')?.href ?? '/';

    return home === '/' ? '' : home.replace(/\/$/, '');
});

const hrefFor = (key: SitePageKey): string =>
    props.site.pages.find((page) => page.key === key)?.href ??
    (slugs[key] === ''
        ? baseHref.value || '/'
        : `${baseHref.value}/${slugs[key]}`);

const pages = computed(() =>
    pageKeys.value.map((key) => ({
        key,
        label: pageLabels[key],
        href: hrefFor(key),
    })),
);

const currentPage = computed<SitePageKey>(() =>
    pageKeys.value.includes(props.page) ? props.page : 'home',
);

const ctaPage = computed<SitePageKey | null>(() =>
    pageKeys.value.includes('contact') ? 'contact' : null,
);

const sections = computed(() =>
    content.value.layout.order.filter(
        (key) =>
            pageSections[currentPage.value].includes(key) && isVisible(key),
    ),
);

const compact = computed(() => currentPage.value === 'home');

// A page opens with its first section's own heading when that section can lend it.
const lending: SiteSectionKey[] = ['services', 'portfolio', 'pricing'];
const headerSection = computed<SiteSectionKey | null>(() => {
    const first = sections.value[0];

    return !compact.value && first && lending.includes(first) ? first : null;
});

const header = computed(() => {
    if (
        currentPage.value === 'home' ||
        ['about', 'contact'].includes(currentPage.value)
    ) {
        return null;
    }

    const section = headerSection.value
        ? content.value[headerSection.value]
        : null;

    return section && 'title' in section
        ? {
              title: section.title,
              intro: 'intro' in section ? section.intro : null,
          }
        : { title: pageLabels[currentPage.value], intro: null };
});

const components: Record<SiteSectionKey, Component> = {
    featured: SiteFeatured,
    services: SiteServices,
    industries: SiteIndustries,
    process: SiteProcess,
    portfolio: SitePortfolio,
    pricing: SitePricing,
    about: SiteAbout,
    testimonials: SiteTestimonials,
    faq: SiteFaq,
    booking: SiteBooking,
    contact: SiteContact,
};

function part(name: SitePart): Record<string, unknown> {
    if (!props.editing) {
        return {};
    }

    return {
        class: [
            'relative cursor-pointer outline-2 -outline-offset-2 transition-[outline-color]',
            props.selected === name
                ? 'outline outline-sky-500'
                : 'outline-transparent hover:outline hover:outline-sky-400/70',
        ],
        onClick: (event: MouseEvent) => {
            event.preventDefault();
            event.stopPropagation();
            emit('select', name);
        },
    };
}

const context: SiteContext = {
    site: computed(() => props.site),
    theme,
    page: currentPage,
    editing: computed(() => props.editing),
    selected: computed(() => props.selected),
    enquiryUrl: computed(() => props.enquiryUrl),
    formToken: computed(() => props.formToken),
    pages,
    hasPage: (key) => pageKeys.value.includes(key),
    hrefFor,
    goTo: (key, event) => {
        event?.preventDefault();
        emit('page', key);
    },
    ctaPage,
    variant: (name) => content.value.design.variants[name],
    part,
};

provide(siteKey, context);

const rootStyle = computed(() => ({
    '--site-primary': brand.value.primary_color,
    '--site-secondary': brand.value.secondary_color,
    '--site-accent': brand.value.accent_color,
    fontFamily: fonts[props.site.font] ?? fonts.sans,
    ...(props.site.template === 'bold'
        ? { backgroundColor: brand.value.secondary_color }
        : {}),
    ...(props.site.template === 'midnight'
        ? {
              backgroundImage:
                  'radial-gradient(60rem 28rem at 85% -8%, color-mix(in srgb, var(--site-primary) 28%, transparent), transparent), radial-gradient(40rem 24rem at -5% 40%, color-mix(in srgb, var(--site-accent) 14%, transparent), transparent)',
          }
        : {}),
}));
</script>

<template>
    <div
        class="agency-site @container relative min-h-full antialiased"
        :class="theme.root"
        :style="rootStyle"
    >
        <SiteNav />

        <main>
            <SiteHero v-if="currentPage === 'home'" />
            <SitePageHeader
                v-else-if="header"
                :title="header.title"
                :intro="header.intro"
            />

            <component
                :is="components[key]"
                v-for="(key, index) in sections"
                :key="`${currentPage}-${key}`"
                :alt="
                    currentPage === 'home'
                        ? index % 2 === 1
                        : index % 2 === 1 && !header
                "
                :compact="compact"
                :headless="key === headerSection"
            />

            <SiteCta
                v-if="
                    content.cta.enabled && currentPage !== 'contact' && ctaPage
                "
            />
        </main>

        <SiteFooter />
    </div>
</template>
