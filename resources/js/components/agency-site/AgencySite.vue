<script setup lang="ts">
import { useForm } from '@inertiajs/vue3';
import {
    ArrowRight,
    CalendarCheck,
    CheckCircle2,
    Globe,
    Loader2,
    Mail,
    MapPin,
    MessageCircle,
    Orbit,
    Phone,
    Quote,
} from '@lucide/vue';
import { computed, ref } from 'vue';
import { formatMoney } from '@/lib/format';
import type {
    AgencySiteData,
    SitePackage,
    SitePart,
    SiteSectionKey,
} from '@/components/agency-site/types';

/**
 * An agency website. Laid out with container queries, so the editor can
 * preview it at desktop, tablet and phone widths inside the app.
 */
const props = withDefaults(
    defineProps<{
        site: AgencySiteData;
        editing?: boolean;
        selected?: SitePart | null;
        enquiryUrl?: string | null;
        formToken?: string | null;
    }>(),
    { editing: false, selected: null, enquiryUrl: null, formToken: null },
);

const emit = defineEmits<{ select: [part: SitePart] }>();

const content = computed(() => props.site.content);
const brand = computed(() => props.site.brand);

const fonts = {
    sans: 'ui-sans-serif, system-ui, -apple-system, "Segoe UI", Roboto, "Helvetica Neue", Arial, sans-serif',
    serif: 'Georgia, Cambria, "Times New Roman", Times, serif',
    rounded:
        'ui-rounded, "SF Pro Rounded", "Nunito", "Varela Round", system-ui, sans-serif',
} as const;

const themes = {
    modern: {
        root: 'bg-white text-slate-900',
        muted: 'text-slate-600',
        alt: 'bg-slate-50',
        card: 'rounded-2xl border border-slate-200 bg-white shadow-sm',
        heading: 'font-semibold tracking-tight',
        eyebrow: 'text-xs font-semibold uppercase tracking-[0.18em]',
        input: 'border-slate-300 bg-white text-slate-900 placeholder:text-slate-400',
        nav: 'bg-white/85 text-slate-900 backdrop-blur border-b border-slate-200/70',
        button: 'rounded-full',
    },
    classic: {
        root: 'bg-[#faf7f2] text-stone-900',
        muted: 'text-stone-600',
        alt: 'bg-white',
        card: 'rounded-md border border-stone-200 bg-white',
        heading: 'font-serif font-medium',
        eyebrow: 'text-xs uppercase tracking-[0.25em] font-serif italic',
        input: 'border-stone-300 bg-white text-stone-900 placeholder:text-stone-400',
        nav: 'bg-[#faf7f2]/90 text-stone-900 backdrop-blur border-b border-stone-200',
        button: 'rounded-sm',
    },
    bold: {
        root: 'text-white',
        muted: 'text-white/70',
        alt: 'bg-black/25',
        card: 'rounded-xl bg-white/[0.06] ring-1 ring-white/10',
        heading: 'font-black uppercase tracking-tight',
        eyebrow: 'text-xs font-bold uppercase tracking-[0.2em]',
        input: 'border-white/15 bg-white/10 text-white placeholder:text-white/40',
        nav: 'text-white backdrop-blur bg-black/30 border-b border-white/10',
        button: 'rounded-lg',
    },
} as const;

const theme = computed(() => themes[props.site.template] ?? themes.modern);

const rootStyle = computed(() => ({
    '--site-primary': brand.value.primary_color,
    '--site-secondary': brand.value.secondary_color,
    '--site-accent': brand.value.accent_color,
    fontFamily: fonts[props.site.font] ?? fonts.sans,
    ...(props.site.template === 'bold'
        ? { backgroundColor: brand.value.secondary_color }
        : {}),
}));

const sectionTitles: Record<SiteSectionKey, string> = {
    services: 'Services',
    industries: 'Industries',
    portfolio: 'Our work',
    pricing: 'Pricing',
    about: 'About',
    testimonials: 'Reviews',
    booking: 'Book',
    contact: 'Contact',
};

const visibleSections = computed(() =>
    content.value.layout.order.filter((key) => {
        if (!content.value[key].enabled) {
            return false;
        }

        if (key === 'testimonials') {
            return content.value.testimonials.items.length > 0;
        }

        if (key === 'portfolio') {
            return props.editing || props.site.tours.length > 0;
        }

        if (key === 'pricing') {
            return props.editing || props.site.packages.length > 0;
        }

        if (key === 'industries') {
            return props.site.markets.length > 0;
        }

        return true;
    }),
);

const navLinks = computed(() =>
    visibleSections.value
        .filter((key) => key !== 'booking' && key !== 'contact')
        .slice(0, 4),
);

const ctaTarget = computed(() =>
    visibleSections.value.includes('booking')
        ? 'booking'
        : visibleSections.value.includes('contact')
          ? 'contact'
          : null,
);

const initials = computed(
    () =>
        brand.value.name
            .split(/\s+/)
            .slice(0, 2)
            .map((word) => word.charAt(0).toUpperCase())
            .join('') || 'A',
);

const whatsappUrl = computed(() => {
    const digits = props.site.contact.whatsapp?.replace(/\D/g, '');

    return digits ? `https://wa.me/${digits}` : null;
});

const socialLinks = computed(() =>
    (Object.entries(content.value.socials) as [string, string | null][]).filter(
        (entry): entry is [string, string] => Boolean(entry[1]),
    ),
);

const socialLabels: Record<string, string> = {
    facebook: 'Facebook',
    instagram: 'Instagram',
    linkedin: 'LinkedIn',
    youtube: 'YouTube',
    tiktok: 'TikTok',
    x: 'X',
};

const year = new Date().getFullYear();

/** In the editor a click selects a part of the page instead of following it. */
function partClass(part: SitePart): string[] {
    if (!props.editing) {
        return [];
    }

    return [
        'relative cursor-pointer outline-2 -outline-offset-2 transition-[outline-color]',
        props.selected === part
            ? 'outline outline-sky-500'
            : 'outline-transparent hover:outline hover:outline-sky-400/70',
    ];
}

function onPartClick(part: SitePart, event: MouseEvent): void {
    if (!props.editing) {
        return;
    }

    event.preventDefault();
    event.stopPropagation();
    emit('select', part);
}

function goTo(target: string, event: MouseEvent): void {
    event.preventDefault();

    if (props.editing) {
        emit('select', target as SitePart);

        return;
    }

    document
        .getElementById(`site-${target}`)
        ?.scrollIntoView({ behavior: 'smooth' });
}

// Contact and booking forms.
const sent = ref<{ contact: boolean; booking: boolean }>({
    contact: false,
    booking: false,
});

const contactForm = useForm({
    kind: 'contact',
    name: '',
    email: '',
    phone: '',
    message: '',
    hp_note: '',
    form_token: props.formToken ?? '',
});

const bookingForm = useForm({
    kind: 'booking',
    name: '',
    email: '',
    phone: '',
    company: '',
    business_type: '',
    location: '',
    preferred_date: '',
    message: '',
    hp_note: '',
    form_token: props.formToken ?? '',
});

function send(kind: 'contact' | 'booking'): void {
    const form = kind === 'contact' ? contactForm : bookingForm;

    if (props.editing || !props.enquiryUrl) {
        return;
    }

    form.post(props.enquiryUrl, {
        preserveScroll: true,
        preserveState: true,
        onSuccess: () => {
            sent.value[kind] = true;
            form.reset('name', 'email', 'phone', 'message');
        },
    });
}

function packageFeatures(item: SitePackage): string[] {
    return [
        item.scenes ? `Up to ${item.scenes} 360° scenes` : null,
        item.includes_hotspots ? 'Interactive hotspots' : null,
        item.includes_floor_plan ? 'Floor plan' : null,
        item.includes_branding ? 'Your branding on the tour' : null,
        item.delivery_days ? `Delivered in ${item.delivery_days} days` : null,
        item.hosting_months
            ? `${item.hosting_months} months of hosting included`
            : null,
        ...item.add_ons.map(
            (addOn) =>
                `Add-on: ${addOn.name} (${formatMoney(addOn.price_cents, item.currency)})`,
        ),
    ].filter((feature): feature is string => feature !== null);
}

/** Choosing a package fills in the booking form for the visitor. */
function choosePackage(item: SitePackage, event: MouseEvent): void {
    if (!props.editing && ctaTarget.value === 'booking') {
        bookingForm.message = `I am interested in the ${item.name} package.`;
    }

    if (ctaTarget.value) {
        goTo(ctaTarget.value, event);
    }
}

const today = new Date().toISOString().slice(0, 10);
</script>

<template>
    <div
        class="agency-site @container min-h-full antialiased"
        :class="theme.root"
        :style="rootStyle"
    >
        <!-- Navigation -->
        <header class="sticky top-0 z-30" :class="theme.nav">
            <div
                class="mx-auto flex max-w-6xl items-center justify-between gap-4 px-5 py-3"
            >
                <a
                    href="#site-top"
                    class="flex min-w-0 items-center gap-2.5"
                    @click="goTo('hero', $event)"
                >
                    <img
                        v-if="brand.logo_url"
                        :src="brand.logo_url"
                        :alt="brand.name"
                        class="h-9 w-auto max-w-[9rem] object-contain"
                    />
                    <span
                        v-else
                        class="flex size-9 shrink-0 items-center justify-center rounded-lg text-sm font-bold text-white"
                        :style="{ background: 'var(--site-primary)' }"
                        >{{ initials }}</span
                    >
                    <span class="truncate font-semibold" :class="theme.heading">
                        {{ brand.name }}
                    </span>
                </a>
                <nav class="hidden items-center gap-6 text-sm @3xl:flex">
                    <a
                        v-for="key in navLinks"
                        :key="key"
                        :href="`#site-${key}`"
                        class="opacity-80 transition hover:opacity-100"
                        @click="goTo(key, $event)"
                        >{{ sectionTitles[key] }}</a
                    >
                </nav>
                <a
                    v-if="ctaTarget"
                    :href="`#site-${ctaTarget}`"
                    class="shrink-0 px-4 py-2 text-sm font-semibold text-white shadow-sm transition hover:brightness-110"
                    :class="theme.button"
                    :style="{ background: 'var(--site-primary)' }"
                    @click="goTo(ctaTarget, $event)"
                    >{{ content.hero.cta_label }}</a
                >
            </div>
        </header>

        <!-- Banner -->
        <section
            id="site-top"
            :class="partClass('hero')"
            @click="onPartClick('hero', $event)"
        >
            <div
                v-if="site.template === 'classic'"
                class="mx-auto grid max-w-6xl items-center gap-10 px-5 py-14 @3xl:grid-cols-2 @3xl:py-20"
            >
                <div class="space-y-6">
                    <p
                        :class="theme.eyebrow"
                        :style="{ color: 'var(--site-accent)' }"
                    >
                        Virtual tour agency
                    </p>
                    <h1
                        class="text-4xl leading-tight @3xl:text-5xl"
                        :class="theme.heading"
                    >
                        {{ content.hero.headline }}
                    </h1>
                    <p
                        v-if="content.hero.subheadline"
                        class="text-lg"
                        :class="theme.muted"
                    >
                        {{ content.hero.subheadline }}
                    </p>
                    <div class="flex flex-wrap gap-3">
                        <a
                            v-if="ctaTarget"
                            :href="`#site-${ctaTarget}`"
                            class="inline-flex items-center gap-2 px-6 py-3 font-semibold text-white"
                            :class="theme.button"
                            :style="{ background: 'var(--site-primary)' }"
                            @click="goTo(ctaTarget, $event)"
                            >{{ content.hero.cta_label }}
                            <ArrowRight class="size-4"
                        /></a>
                        <a
                            v-if="visibleSections.includes('portfolio')"
                            href="#site-portfolio"
                            class="inline-flex items-center gap-2 border px-6 py-3 font-semibold"
                            :class="theme.button"
                            :style="{
                                borderColor: 'var(--site-accent)',
                                color: 'var(--site-accent)',
                            }"
                            @click="goTo('portfolio', $event)"
                            >See our work</a
                        >
                    </div>
                </div>
                <div
                    class="aspect-[4/3] overflow-hidden rounded-md bg-stone-200 shadow-xl"
                >
                    <img
                        v-if="site.banner_url"
                        :src="site.banner_url"
                        alt=""
                        class="size-full object-cover"
                    />
                    <div
                        v-else
                        class="flex size-full items-center justify-center"
                        :style="{
                            background:
                                'linear-gradient(135deg, var(--site-primary), var(--site-secondary))',
                        }"
                    >
                        <Orbit class="size-16 text-white/60" />
                    </div>
                </div>
            </div>

            <div
                v-else
                class="relative isolate flex min-h-[30rem] items-end overflow-hidden @3xl:min-h-[36rem]"
            >
                <img
                    v-if="site.banner_url"
                    :src="site.banner_url"
                    alt=""
                    class="absolute inset-0 -z-20 size-full object-cover"
                />
                <div
                    v-else
                    class="absolute inset-0 -z-20"
                    :style="{
                        background:
                            'radial-gradient(circle at 20% 20%, var(--site-primary), var(--site-secondary) 70%)',
                    }"
                />
                <div
                    class="absolute inset-0 -z-10"
                    :class="
                        site.template === 'bold'
                            ? 'bg-gradient-to-t from-black via-black/70 to-black/30'
                            : 'bg-gradient-to-t from-black/80 via-black/40 to-black/10'
                    "
                />
                <div
                    class="mx-auto w-full max-w-6xl space-y-6 px-5 pt-24 pb-14 text-white @3xl:pb-20"
                >
                    <p
                        :class="theme.eyebrow"
                        :style="{ color: 'var(--site-accent)' }"
                    >
                        360° virtual tours
                    </p>
                    <h1
                        class="max-w-3xl text-4xl leading-[1.05] @3xl:text-6xl"
                        :class="theme.heading"
                    >
                        {{ content.hero.headline }}
                    </h1>
                    <p
                        v-if="content.hero.subheadline"
                        class="max-w-2xl text-lg text-white/85"
                    >
                        {{ content.hero.subheadline }}
                    </p>
                    <div class="flex flex-wrap gap-3">
                        <a
                            v-if="ctaTarget"
                            :href="`#site-${ctaTarget}`"
                            class="inline-flex items-center gap-2 px-6 py-3 font-semibold text-white shadow-lg transition hover:brightness-110"
                            :class="theme.button"
                            :style="{ background: 'var(--site-primary)' }"
                            @click="goTo(ctaTarget, $event)"
                            >{{ content.hero.cta_label }}
                            <ArrowRight class="size-4"
                        /></a>
                        <a
                            v-if="visibleSections.includes('portfolio')"
                            href="#site-portfolio"
                            class="inline-flex items-center gap-2 bg-white/10 px-6 py-3 font-semibold text-white ring-1 ring-white/30 backdrop-blur transition hover:bg-white/20"
                            :class="theme.button"
                            @click="goTo('portfolio', $event)"
                            >See our work</a
                        >
                    </div>
                </div>
            </div>
        </section>

        <!-- Sections, in the agency's order -->
        <template v-for="(key, index) in visibleSections" :key="key">
            <section
                :id="`site-${key}`"
                class="scroll-mt-16 px-5 py-16 @3xl:py-24"
                :class="[index % 2 === 0 ? '' : theme.alt, ...partClass(key)]"
                @click="onPartClick(key, $event)"
            >
                <div class="mx-auto max-w-6xl">
                    <!-- Services -->
                    <template v-if="key === 'services'">
                        <div class="max-w-2xl space-y-3">
                            <h2
                                class="text-3xl @3xl:text-4xl"
                                :class="theme.heading"
                            >
                                {{ content.services.title }}
                            </h2>
                            <p
                                v-if="content.services.intro"
                                :class="theme.muted"
                            >
                                {{ content.services.intro }}
                            </p>
                        </div>
                        <div
                            class="mt-10 grid gap-5 @2xl:grid-cols-2 @5xl:grid-cols-3"
                        >
                            <article
                                v-for="(service, serviceIndex) in content
                                    .services.items"
                                :key="serviceIndex"
                                class="space-y-3 p-6"
                                :class="theme.card"
                            >
                                <span
                                    class="flex size-10 items-center justify-center rounded-lg text-sm font-bold text-white"
                                    :style="{
                                        background: 'var(--site-primary)',
                                    }"
                                    >{{ serviceIndex + 1 }}</span
                                >
                                <h3 class="text-lg font-semibold">
                                    {{ service.title }}
                                </h3>
                                <p
                                    v-if="service.description"
                                    class="text-sm leading-relaxed"
                                    :class="theme.muted"
                                >
                                    {{ service.description }}
                                </p>
                            </article>
                        </div>
                    </template>

                    <!-- Industries -->
                    <template v-else-if="key === 'industries'">
                        <div class="max-w-2xl space-y-3">
                            <h2
                                class="text-3xl @3xl:text-4xl"
                                :class="theme.heading"
                            >
                                {{ content.industries.title }}
                            </h2>
                            <p
                                v-if="content.industries.intro"
                                :class="theme.muted"
                            >
                                {{ content.industries.intro }}
                            </p>
                        </div>
                        <div class="mt-10 grid gap-4 @2xl:grid-cols-2">
                            <div
                                v-for="market in site.markets"
                                :key="market.value"
                                class="flex gap-4 p-5"
                                :class="theme.card"
                            >
                                <CheckCircle2
                                    class="mt-0.5 size-5 shrink-0"
                                    :style="{ color: 'var(--site-accent)' }"
                                />
                                <div>
                                    <h3 class="font-semibold">
                                        {{ market.label }}
                                    </h3>
                                    <p
                                        class="mt-1 text-sm"
                                        :class="theme.muted"
                                    >
                                        {{ market.pitch }}
                                    </p>
                                </div>
                            </div>
                        </div>
                    </template>

                    <!-- Portfolio -->
                    <template v-else-if="key === 'portfolio'">
                        <div
                            class="flex flex-wrap items-end justify-between gap-4"
                        >
                            <div class="max-w-2xl space-y-3">
                                <h2
                                    class="text-3xl @3xl:text-4xl"
                                    :class="theme.heading"
                                >
                                    {{ content.portfolio.title }}
                                </h2>
                                <p
                                    v-if="content.portfolio.intro"
                                    :class="theme.muted"
                                >
                                    {{ content.portfolio.intro }}
                                </p>
                            </div>
                            <a
                                v-if="site.gallery_url && site.tours.length"
                                :href="site.gallery_url"
                                class="inline-flex items-center gap-1 text-sm font-semibold"
                                :style="{ color: 'var(--site-primary)' }"
                                >See all tours <ArrowRight class="size-4"
                            /></a>
                        </div>
                        <div
                            v-if="site.tours.length"
                            class="mt-10 grid gap-5 @2xl:grid-cols-2 @5xl:grid-cols-3"
                        >
                            <a
                                v-for="tour in site.tours"
                                :key="tour.id"
                                :href="tour.url"
                                target="_blank"
                                rel="noopener"
                                class="group overflow-hidden"
                                :class="theme.card"
                            >
                                <div
                                    class="relative aspect-video overflow-hidden bg-black/10"
                                >
                                    <img
                                        v-if="tour.cover_url"
                                        :src="tour.cover_url"
                                        :alt="tour.title"
                                        class="size-full object-cover transition duration-500 group-hover:scale-105"
                                        loading="lazy"
                                    />
                                    <span
                                        class="absolute top-3 left-3 inline-flex items-center gap-1 rounded-full bg-black/60 px-2.5 py-1 text-xs font-medium text-white backdrop-blur"
                                    >
                                        <Orbit class="size-3.5" /> 360° tour
                                    </span>
                                </div>
                                <div class="space-y-1 p-4">
                                    <h3 class="font-semibold">
                                        {{ tour.title }}
                                    </h3>
                                    <p
                                        v-if="tour.location"
                                        class="flex items-center gap-1 text-sm"
                                        :class="theme.muted"
                                    >
                                        <MapPin class="size-3.5" />
                                        {{ tour.location }}
                                    </p>
                                </div>
                            </a>
                        </div>
                        <p
                            v-else
                            class="mt-10 rounded-xl border border-dashed p-8 text-center text-sm"
                            :class="theme.muted"
                        >
                            Your published public tours appear here. Visitors
                            won't see this section until you publish one.
                        </p>
                    </template>

                    <!-- Pricing -->
                    <template v-else-if="key === 'pricing'">
                        <div class="max-w-2xl space-y-3">
                            <h2
                                class="text-3xl @3xl:text-4xl"
                                :class="theme.heading"
                            >
                                {{ content.pricing.title }}
                            </h2>
                            <p
                                v-if="content.pricing.intro"
                                :class="theme.muted"
                            >
                                {{ content.pricing.intro }}
                            </p>
                        </div>
                        <div
                            v-if="site.packages.length"
                            class="mt-10 grid items-start gap-5 @2xl:grid-cols-2 @5xl:grid-cols-3"
                        >
                            <article
                                v-for="item in site.packages"
                                :key="item.id"
                                class="relative flex flex-col gap-5 p-6"
                                :class="theme.card"
                                :style="
                                    item.is_featured
                                        ? {
                                              boxShadow:
                                                  '0 0 0 2px var(--site-primary)',
                                          }
                                        : {}
                                "
                            >
                                <span
                                    v-if="item.is_featured"
                                    class="absolute -top-3 left-6 rounded-full px-3 py-1 text-xs font-semibold text-white"
                                    :style="{
                                        background: 'var(--site-primary)',
                                    }"
                                    >Most popular</span
                                >
                                <div class="space-y-2">
                                    <h3 class="text-lg font-semibold">
                                        {{ item.name }}
                                    </h3>
                                    <p class="flex items-baseline gap-1.5">
                                        <span class="text-3xl font-bold">{{
                                            formatMoney(
                                                item.price_cents,
                                                item.currency,
                                            )
                                        }}</span>
                                        <span
                                            v-if="item.billing !== 'one_off'"
                                            class="text-sm"
                                            :class="theme.muted"
                                            >{{
                                                item.billing === 'monthly'
                                                    ? '/ month'
                                                    : '/ year'
                                            }}</span
                                        >
                                    </p>
                                    <p
                                        v-if="item.description"
                                        class="text-sm"
                                        :class="theme.muted"
                                    >
                                        {{ item.description }}
                                    </p>
                                </div>
                                <ul class="flex-1 space-y-2 text-sm">
                                    <li
                                        v-for="feature in packageFeatures(item)"
                                        :key="feature"
                                        class="flex items-start gap-2"
                                    >
                                        <CheckCircle2
                                            class="mt-0.5 size-4 shrink-0"
                                            :style="{
                                                color: 'var(--site-accent)',
                                            }"
                                        />
                                        {{ feature }}
                                    </li>
                                </ul>
                                <a
                                    v-if="ctaTarget"
                                    :href="`#site-${ctaTarget}`"
                                    class="inline-flex h-11 items-center justify-center font-semibold transition hover:brightness-110"
                                    :class="[
                                        theme.button,
                                        item.is_featured
                                            ? 'text-white'
                                            : 'border',
                                    ]"
                                    :style="
                                        item.is_featured
                                            ? {
                                                  background:
                                                      'var(--site-primary)',
                                              }
                                            : {
                                                  borderColor:
                                                      'var(--site-primary)',
                                                  color: 'var(--site-primary)',
                                              }
                                    "
                                    @click="choosePackage(item, $event)"
                                    >Choose {{ item.name }}</a
                                >
                            </article>
                        </div>
                        <p
                            v-else
                            class="mt-10 rounded-xl border border-dashed p-8 text-center text-sm"
                            :class="theme.muted"
                        >
                            Add packages on the Services &amp; pricing page and
                            they appear here. Visitors won't see this section
                            until you do.
                        </p>
                    </template>

                    <!-- About -->
                    <template v-else-if="key === 'about'">
                        <div class="grid gap-10 @3xl:grid-cols-[1fr_1.4fr]">
                            <h2
                                class="text-3xl @3xl:text-4xl"
                                :class="theme.heading"
                            >
                                {{ content.about.title }}
                            </h2>
                            <div class="space-y-6">
                                <p
                                    v-if="content.about.body"
                                    class="text-lg leading-relaxed whitespace-pre-line"
                                    :class="theme.muted"
                                >
                                    {{ content.about.body }}
                                </p>
                                <p
                                    v-if="site.contact.service_areas"
                                    class="flex items-start gap-2 text-sm"
                                >
                                    <MapPin
                                        class="mt-0.5 size-4 shrink-0"
                                        :style="{ color: 'var(--site-accent)' }"
                                    />
                                    <span
                                        ><strong>Areas we cover:</strong>
                                        {{ site.contact.service_areas }}</span
                                    >
                                </p>
                            </div>
                        </div>
                    </template>

                    <!-- Testimonials -->
                    <template v-else-if="key === 'testimonials'">
                        <h2
                            class="text-3xl @3xl:text-4xl"
                            :class="theme.heading"
                        >
                            What clients say
                        </h2>
                        <div
                            class="mt-10 grid gap-5 @2xl:grid-cols-2 @5xl:grid-cols-3"
                        >
                            <figure
                                v-for="(
                                    testimonial, testimonialIndex
                                ) in content.testimonials.items"
                                :key="testimonialIndex"
                                class="flex flex-col gap-4 p-6"
                                :class="theme.card"
                            >
                                <Quote
                                    class="size-6"
                                    :style="{ color: 'var(--site-accent)' }"
                                />
                                <blockquote class="flex-1 leading-relaxed">
                                    {{ testimonial.quote }}
                                </blockquote>
                                <figcaption class="text-sm">
                                    <span class="font-semibold">{{
                                        testimonial.author
                                    }}</span>
                                    <span
                                        v-if="testimonial.role"
                                        :class="theme.muted"
                                    >
                                        · {{ testimonial.role }}</span
                                    >
                                </figcaption>
                            </figure>
                        </div>
                    </template>

                    <!-- Booking -->
                    <template v-else-if="key === 'booking'">
                        <div class="grid gap-10 @4xl:grid-cols-[1fr_1.3fr]">
                            <div class="space-y-4">
                                <CalendarCheck
                                    class="size-8"
                                    :style="{ color: 'var(--site-primary)' }"
                                />
                                <h2
                                    class="text-3xl @3xl:text-4xl"
                                    :class="theme.heading"
                                >
                                    {{ content.booking.title }}
                                </h2>
                                <p
                                    v-if="content.booking.intro"
                                    :class="theme.muted"
                                >
                                    {{ content.booking.intro }}
                                </p>
                            </div>
                            <div class="p-6" :class="theme.card">
                                <div
                                    v-if="sent.booking"
                                    class="flex flex-col items-center gap-3 py-10 text-center"
                                >
                                    <CheckCircle2
                                        class="size-10"
                                        :style="{ color: 'var(--site-accent)' }"
                                    />
                                    <p class="text-lg font-semibold">
                                        Request received
                                    </p>
                                    <p class="text-sm" :class="theme.muted">
                                        Thanks! {{ brand.name }} will be in
                                        touch to confirm your shoot.
                                    </p>
                                </div>
                                <form
                                    v-else
                                    class="grid gap-4 @xl:grid-cols-2"
                                    @submit.prevent="send('booking')"
                                >
                                    <input
                                        v-model="bookingForm.hp_note"
                                        type="text"
                                        name="hp_note"
                                        tabindex="-1"
                                        autocomplete="off"
                                        class="hidden"
                                        aria-hidden="true"
                                    />
                                    <label class="grid gap-1.5 text-sm">
                                        Your name
                                        <input
                                            v-model="bookingForm.name"
                                            required
                                            maxlength="120"
                                            class="h-10 rounded-md border px-3"
                                            :class="theme.input"
                                        />
                                        <span
                                            v-if="bookingForm.errors.name"
                                            class="text-xs text-red-500"
                                            >{{ bookingForm.errors.name }}</span
                                        >
                                    </label>
                                    <label class="grid gap-1.5 text-sm">
                                        Email
                                        <input
                                            v-model="bookingForm.email"
                                            type="email"
                                            required
                                            maxlength="255"
                                            class="h-10 rounded-md border px-3"
                                            :class="theme.input"
                                        />
                                        <span
                                            v-if="bookingForm.errors.email"
                                            class="text-xs text-red-500"
                                            >{{
                                                bookingForm.errors.email
                                            }}</span
                                        >
                                    </label>
                                    <label class="grid gap-1.5 text-sm">
                                        Phone
                                        <input
                                            v-model="bookingForm.phone"
                                            type="tel"
                                            maxlength="40"
                                            class="h-10 rounded-md border px-3"
                                            :class="theme.input"
                                        />
                                        <span
                                            v-if="bookingForm.errors.phone"
                                            class="text-xs text-red-500"
                                            >{{
                                                bookingForm.errors.phone
                                            }}</span
                                        >
                                    </label>
                                    <label class="grid gap-1.5 text-sm">
                                        Business name
                                        <input
                                            v-model="bookingForm.company"
                                            maxlength="120"
                                            class="h-10 rounded-md border px-3"
                                            :class="theme.input"
                                        />
                                    </label>
                                    <label
                                        v-if="site.markets.length"
                                        class="grid gap-1.5 text-sm"
                                    >
                                        Type of business
                                        <select
                                            v-model="bookingForm.business_type"
                                            class="h-10 rounded-md border px-3"
                                            :class="theme.input"
                                        >
                                            <option value="">Choose…</option>
                                            <option
                                                v-for="market in site.markets"
                                                :key="market.value"
                                                :value="market.value"
                                                class="text-slate-900"
                                            >
                                                {{ market.label }}
                                            </option>
                                        </select>
                                    </label>
                                    <label class="grid gap-1.5 text-sm">
                                        Preferred date
                                        <input
                                            v-model="bookingForm.preferred_date"
                                            type="date"
                                            :min="today"
                                            class="h-10 rounded-md border px-3"
                                            :class="theme.input"
                                        />
                                        <span
                                            v-if="
                                                bookingForm.errors
                                                    .preferred_date
                                            "
                                            class="text-xs text-red-500"
                                            >{{
                                                bookingForm.errors
                                                    .preferred_date
                                            }}</span
                                        >
                                    </label>
                                    <label
                                        class="grid gap-1.5 text-sm @xl:col-span-2"
                                    >
                                        Address of the space
                                        <input
                                            v-model="bookingForm.location"
                                            maxlength="255"
                                            class="h-10 rounded-md border px-3"
                                            :class="theme.input"
                                        />
                                    </label>
                                    <label
                                        class="grid gap-1.5 text-sm @xl:col-span-2"
                                    >
                                        Anything we should know?
                                        <textarea
                                            v-model="bookingForm.message"
                                            rows="3"
                                            maxlength="2000"
                                            class="rounded-md border px-3 py-2"
                                            :class="theme.input"
                                        />
                                        <span
                                            v-if="bookingForm.errors.message"
                                            class="text-xs text-red-500"
                                            >{{
                                                bookingForm.errors.message
                                            }}</span
                                        >
                                    </label>
                                    <button
                                        type="submit"
                                        class="inline-flex h-11 items-center justify-center gap-2 font-semibold text-white transition hover:brightness-110 disabled:opacity-60 @xl:col-span-2"
                                        :class="theme.button"
                                        :style="{
                                            background: 'var(--site-primary)',
                                        }"
                                        :disabled="
                                            bookingForm.processing || editing
                                        "
                                    >
                                        <Loader2
                                            v-if="bookingForm.processing"
                                            class="size-4 animate-spin"
                                        />
                                        Request a booking
                                    </button>
                                </form>
                            </div>
                        </div>
                    </template>

                    <!-- Contact -->
                    <template v-else-if="key === 'contact'">
                        <div class="grid gap-10 @4xl:grid-cols-[1fr_1.3fr]">
                            <div class="space-y-6">
                                <div class="space-y-3">
                                    <h2
                                        class="text-3xl @3xl:text-4xl"
                                        :class="theme.heading"
                                    >
                                        {{ content.contact.title }}
                                    </h2>
                                    <p
                                        v-if="content.contact.intro"
                                        :class="theme.muted"
                                    >
                                        {{ content.contact.intro }}
                                    </p>
                                </div>
                                <ul class="space-y-3 text-sm">
                                    <li
                                        v-if="site.contact.email"
                                        class="flex items-center gap-3"
                                    >
                                        <Mail
                                            class="size-4"
                                            :style="{
                                                color: 'var(--site-accent)',
                                            }"
                                        />
                                        <a
                                            :href="`mailto:${site.contact.email}`"
                                            class="hover:underline"
                                            >{{ site.contact.email }}</a
                                        >
                                    </li>
                                    <li
                                        v-if="site.contact.phone"
                                        class="flex items-center gap-3"
                                    >
                                        <Phone
                                            class="size-4"
                                            :style="{
                                                color: 'var(--site-accent)',
                                            }"
                                        />
                                        <a
                                            :href="`tel:${site.contact.phone}`"
                                            class="hover:underline"
                                            >{{ site.contact.phone }}</a
                                        >
                                    </li>
                                    <li
                                        v-if="whatsappUrl"
                                        class="flex items-center gap-3"
                                    >
                                        <MessageCircle
                                            class="size-4"
                                            :style="{
                                                color: 'var(--site-accent)',
                                            }"
                                        />
                                        <a
                                            :href="whatsappUrl"
                                            target="_blank"
                                            rel="noopener"
                                            class="hover:underline"
                                            >Chat on WhatsApp</a
                                        >
                                    </li>
                                    <li
                                        v-if="site.contact.location"
                                        class="flex items-center gap-3"
                                    >
                                        <MapPin
                                            class="size-4"
                                            :style="{
                                                color: 'var(--site-accent)',
                                            }"
                                        />
                                        {{ site.contact.location }}
                                    </li>
                                </ul>
                            </div>
                            <div class="p-6" :class="theme.card">
                                <div
                                    v-if="sent.contact"
                                    class="flex flex-col items-center gap-3 py-10 text-center"
                                >
                                    <CheckCircle2
                                        class="size-10"
                                        :style="{ color: 'var(--site-accent)' }"
                                    />
                                    <p class="text-lg font-semibold">
                                        Message sent
                                    </p>
                                    <p class="text-sm" :class="theme.muted">
                                        Thanks! {{ brand.name }} will reply
                                        soon.
                                    </p>
                                </div>
                                <form
                                    v-else
                                    class="grid gap-4 @xl:grid-cols-2"
                                    @submit.prevent="send('contact')"
                                >
                                    <input
                                        v-model="contactForm.hp_note"
                                        type="text"
                                        name="hp_note"
                                        tabindex="-1"
                                        autocomplete="off"
                                        class="hidden"
                                        aria-hidden="true"
                                    />
                                    <label class="grid gap-1.5 text-sm">
                                        Your name
                                        <input
                                            v-model="contactForm.name"
                                            required
                                            maxlength="120"
                                            class="h-10 rounded-md border px-3"
                                            :class="theme.input"
                                        />
                                        <span
                                            v-if="contactForm.errors.name"
                                            class="text-xs text-red-500"
                                            >{{ contactForm.errors.name }}</span
                                        >
                                    </label>
                                    <label class="grid gap-1.5 text-sm">
                                        Email
                                        <input
                                            v-model="contactForm.email"
                                            type="email"
                                            required
                                            maxlength="255"
                                            class="h-10 rounded-md border px-3"
                                            :class="theme.input"
                                        />
                                        <span
                                            v-if="contactForm.errors.email"
                                            class="text-xs text-red-500"
                                            >{{
                                                contactForm.errors.email
                                            }}</span
                                        >
                                    </label>
                                    <label
                                        class="grid gap-1.5 text-sm @xl:col-span-2"
                                    >
                                        Phone
                                        <input
                                            v-model="contactForm.phone"
                                            type="tel"
                                            maxlength="40"
                                            class="h-10 rounded-md border px-3"
                                            :class="theme.input"
                                        />
                                        <span
                                            v-if="contactForm.errors.phone"
                                            class="text-xs text-red-500"
                                            >{{
                                                contactForm.errors.phone
                                            }}</span
                                        >
                                    </label>
                                    <label
                                        class="grid gap-1.5 text-sm @xl:col-span-2"
                                    >
                                        Message
                                        <textarea
                                            v-model="contactForm.message"
                                            rows="4"
                                            required
                                            maxlength="2000"
                                            class="rounded-md border px-3 py-2"
                                            :class="theme.input"
                                        />
                                        <span
                                            v-if="contactForm.errors.message"
                                            class="text-xs text-red-500"
                                            >{{
                                                contactForm.errors.message
                                            }}</span
                                        >
                                    </label>
                                    <button
                                        type="submit"
                                        class="inline-flex h-11 items-center justify-center gap-2 font-semibold text-white transition hover:brightness-110 disabled:opacity-60 @xl:col-span-2"
                                        :class="theme.button"
                                        :style="{
                                            background: 'var(--site-primary)',
                                        }"
                                        :disabled="
                                            contactForm.processing || editing
                                        "
                                    >
                                        <Loader2
                                            v-if="contactForm.processing"
                                            class="size-4 animate-spin"
                                        />
                                        Send message
                                    </button>
                                </form>
                            </div>
                        </div>
                    </template>
                </div>
            </section>
        </template>

        <!-- Footer -->
        <footer
            class="px-5 py-10 text-sm"
            :class="site.template === 'bold' ? 'bg-black/40' : 'text-white'"
            :style="
                site.template === 'bold'
                    ? {}
                    : { background: 'var(--site-secondary)' }
            "
        >
            <div
                class="mx-auto flex max-w-6xl flex-col gap-6 @3xl:flex-row @3xl:items-center @3xl:justify-between"
            >
                <div class="space-y-1">
                    <p class="font-semibold">{{ brand.name }}</p>
                    <p class="opacity-70">
                        © {{ year }} {{ brand.name }}. All rights reserved.
                    </p>
                </div>
                <div class="flex flex-wrap items-center gap-4">
                    <a
                        v-for="[network, url] in socialLinks"
                        :key="network"
                        :href="url"
                        target="_blank"
                        rel="noopener"
                        class="opacity-80 transition hover:opacity-100"
                        >{{ socialLabels[network] }}</a
                    >
                    <span
                        v-if="!brand.white_label"
                        class="flex items-center gap-1 opacity-60"
                    >
                        <Globe class="size-3.5" /> Powered by
                        {{ brand.site_name }}
                    </span>
                </div>
            </div>
        </footer>
    </div>
</template>
