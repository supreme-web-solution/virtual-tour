<script setup lang="ts">
import { ArrowRight, Globe, Mail, MapPin, Phone } from '@lucide/vue';
import { computed } from 'vue';
import { useSite } from '@/components/agency-site/context';
import SiteLink from '@/components/agency-site/SiteLink.vue';
import SiteLogo from '@/components/agency-site/SiteLogo.vue';

/**
 * The footer. The agency's secondary colour sets the background, so it takes
 * the brand whichever template is chosen.
 */
const site = useSite();

const data = computed(() => site.site.value);
const brand = computed(() => data.value.brand);
const contact = computed(() => data.value.contact);
const variant = computed(() => data.value.content.design.footer.variant);
const year = new Date().getFullYear();

const socials = computed(() =>
    (
        Object.entries(data.value.content.socials) as [string, string | null][]
    ).filter((entry): entry is [string, string] => Boolean(entry[1])),
);

const socialLabels: Record<string, string> = {
    facebook: 'Facebook',
    instagram: 'Instagram',
    linkedin: 'LinkedIn',
    youtube: 'YouTube',
    tiktok: 'TikTok',
    x: 'X',
};

const link = 'opacity-75 transition hover:opacity-100';
</script>

<template>
    <footer
        class="px-5 text-sm text-white"
        :style="{ background: 'var(--site-secondary)' }"
    >
        <!-- Big call to action on top -->
        <div
            v-if="variant === 'cta' && site.ctaPage.value"
            class="mx-auto flex max-w-6xl flex-col items-start gap-5 border-b border-white/15 py-12 @3xl:flex-row @3xl:items-center @3xl:justify-between"
        >
            <p
                class="max-w-xl text-2xl leading-snug font-semibold @3xl:text-3xl"
            >
                {{ data.content.cta.title }}
            </p>
            <SiteLink
                :to="site.ctaPage.value"
                class="inline-flex items-center gap-2 bg-white px-6 py-3 font-semibold text-slate-900 transition hover:brightness-95"
                :class="site.theme.value.button"
                >{{ data.content.hero.cta_label }} <ArrowRight class="size-4"
            /></SiteLink>
        </div>

        <!-- Brand, pages and contact in columns (also under the call to action) -->
        <div
            v-if="variant === 'columns' || variant === 'cta'"
            class="mx-auto grid max-w-6xl gap-10 py-12 @3xl:grid-cols-[1.4fr_1fr_1.2fr]"
        >
            <div class="space-y-3">
                <p class="text-lg font-semibold">{{ brand.name }}</p>
                <p class="max-w-xs opacity-70">
                    {{ data.content.hero.subheadline }}
                </p>
            </div>
            <nav class="space-y-2" aria-label="Footer pages">
                <p
                    class="text-xs font-semibold tracking-widest uppercase opacity-60"
                >
                    Pages
                </p>
                <SiteLink
                    v-for="page in site.pages.value"
                    :key="page.key"
                    :to="page.key"
                    class="block"
                    :class="link"
                    >{{ page.label }}</SiteLink
                >
            </nav>
            <div class="space-y-2">
                <p
                    class="text-xs font-semibold tracking-widest uppercase opacity-60"
                >
                    Get in touch
                </p>
                <p v-if="contact.email" class="flex items-center gap-2">
                    <Mail class="size-4 opacity-70" />
                    <a :href="`mailto:${contact.email}`" :class="link">{{
                        contact.email
                    }}</a>
                </p>
                <p v-if="contact.phone" class="flex items-center gap-2">
                    <Phone class="size-4 opacity-70" />
                    <a :href="`tel:${contact.phone}`" :class="link">{{
                        contact.phone
                    }}</a>
                </p>
                <p v-if="contact.location" class="flex items-center gap-2">
                    <MapPin class="size-4 opacity-70" /> {{ contact.location }}
                </p>
                <div
                    v-if="socials.length"
                    class="flex flex-wrap gap-x-4 gap-y-1 pt-2"
                >
                    <a
                        v-for="[network, url] in socials"
                        :key="network"
                        :href="url"
                        target="_blank"
                        rel="noopener"
                        :class="link"
                        >{{ socialLabels[network] }}</a
                    >
                </div>
            </div>
        </div>

        <!-- Centered brand with links -->
        <div
            v-else-if="variant === 'centered'"
            class="mx-auto flex max-w-6xl flex-col items-center gap-6 py-12 text-center"
        >
            <SiteLogo />
            <p class="max-w-md opacity-70">
                {{ data.content.hero.subheadline }}
            </p>
            <nav
                class="flex flex-wrap justify-center gap-x-6 gap-y-2"
                aria-label="Footer pages"
            >
                <SiteLink
                    v-for="page in site.pages.value"
                    :key="page.key"
                    :to="page.key"
                    :class="link"
                    >{{ page.label }}</SiteLink
                >
            </nav>
            <div
                class="flex flex-wrap justify-center gap-x-5 gap-y-1 opacity-80"
            >
                <a
                    v-if="contact.email"
                    :href="`mailto:${contact.email}`"
                    :class="link"
                    >{{ contact.email }}</a
                >
                <a
                    v-if="contact.phone"
                    :href="`tel:${contact.phone}`"
                    :class="link"
                    >{{ contact.phone }}</a
                >
                <a
                    v-for="[network, url] in socials"
                    :key="network"
                    :href="url"
                    target="_blank"
                    rel="noopener"
                    :class="link"
                    >{{ socialLabels[network] }}</a
                >
            </div>
        </div>

        <!-- Bottom line, always -->
        <div
            class="mx-auto flex max-w-6xl flex-col gap-3 py-6 @3xl:flex-row @3xl:items-center @3xl:justify-between"
            :class="variant === 'minimal' ? '' : 'border-t border-white/15'"
        >
            <p class="flex flex-wrap items-center gap-x-5 gap-y-1">
                <span class="opacity-70"
                    >© {{ year }} {{ brand.name }}. All rights reserved.</span
                >
                <template v-if="variant === 'minimal'">
                    <SiteLink
                        v-for="page in site.pages.value"
                        :key="page.key"
                        :to="page.key"
                        :class="link"
                        >{{ page.label }}</SiteLink
                    >
                </template>
            </p>
            <span
                v-if="!brand.white_label"
                class="flex items-center gap-1 opacity-60"
            >
                <Globe class="size-3.5" /> Powered by {{ brand.site_name }}
            </span>
        </div>
    </footer>
</template>
