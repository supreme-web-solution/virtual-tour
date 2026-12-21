<script setup lang="ts">
import { Menu, X } from '@lucide/vue';
import { computed, ref } from 'vue';
import { useSite } from '@/components/agency-site/context';
import SiteLink from '@/components/agency-site/SiteLink.vue';
import SiteLogo from '@/components/agency-site/SiteLogo.vue';

/**
 * The menu. Its layout, how the current page is marked, whether it stays at
 * the top and whether it floats over the banner all come from the design.
 */
const site = useSite();
const open = ref(false);

const nav = computed(() => site.site.value.content.design.nav);
const content = computed(() => site.site.value.content);

// With a button in the corner, "Contact" would only say the same thing twice.
const links = computed(() =>
    site.pages.value.filter(
        (page) =>
            !(
                nav.value.button &&
                page.key === 'contact' &&
                site.ctaPage.value === 'contact'
            ),
    ),
);

const overlay = computed(
    () =>
        nav.value.overlay &&
        site.page.value === 'home' &&
        content.value.design.variants.hero === 'immersive',
);

const linkStyles = {
    underline:
        'py-1 after:absolute after:inset-x-0 after:-bottom-0.5 after:h-0.5 after:origin-left after:scale-x-0 after:bg-[var(--site-primary)] after:transition-transform hover:after:scale-x-100 data-[active=true]:after:scale-x-100',
    pill: 'rounded-full px-3.5 py-1.5 hover:bg-current/10 data-[active=true]:bg-[var(--site-primary)] data-[active=true]:text-white',
    dot: 'py-1 after:absolute after:-bottom-1.5 after:left-1/2 after:size-1 after:-translate-x-1/2 after:rounded-full after:bg-[var(--site-primary)] after:opacity-0 after:transition-opacity data-[active=true]:after:opacity-100',
    bar: 'py-1.5 before:absolute before:inset-x-0 before:-top-3.5 before:h-0.5 before:bg-[var(--site-primary)] before:opacity-0 before:transition-opacity hover:before:opacity-40 data-[active=true]:before:opacity-100',
} as const;

const linkClass = computed(
    () =>
        `relative inline-flex items-center text-sm font-medium opacity-75 transition hover:opacity-100 data-[active=true]:opacity-100 ${linkStyles[nav.value.style]}`,
);

const half = computed(() => Math.ceil(links.value.length / 2));
const left = computed(() => links.value.slice(0, half.value));
const right = computed(() => links.value.slice(half.value));

const headerClass = computed(() => [
    overlay.value
        ? 'absolute inset-x-0 top-0 z-30 border-b border-white/10 bg-gradient-to-b from-black/50 to-transparent text-white'
        : [
              site.theme.value.nav,
              nav.value.sticky ? 'sticky top-0 z-30' : 'relative z-30',
          ],
]);
</script>

<template>
    <header :class="headerClass">
        <div class="mx-auto max-w-6xl px-5 py-3.5">
            <div
                class="flex items-center justify-between gap-4"
                :class="
                    nav.layout === 'center'
                        ? '@3xl:grid @3xl:grid-cols-[1fr_auto_1fr]'
                        : ''
                "
            >
                <!-- Links on the left, only when the logo sits in the middle -->
                <nav
                    v-if="nav.layout === 'center'"
                    class="hidden items-center gap-6 @3xl:flex"
                    aria-label="Pages"
                >
                    <SiteLink
                        v-for="page in left"
                        :key="page.key"
                        :to="page.key"
                        :class="linkClass"
                        >{{ page.label }}</SiteLink
                    >
                </nav>

                <SiteLogo />

                <nav
                    v-if="nav.layout !== 'center'"
                    class="hidden items-center gap-6 @3xl:flex"
                    :class="nav.layout === 'left' ? 'mr-auto ml-8' : 'mx-auto'"
                    aria-label="Pages"
                >
                    <SiteLink
                        v-for="page in links"
                        :key="page.key"
                        :to="page.key"
                        :class="linkClass"
                        >{{ page.label }}</SiteLink
                    >
                </nav>

                <div
                    class="flex items-center gap-4"
                    :class="nav.layout === 'center' ? '@3xl:justify-end' : ''"
                >
                    <nav
                        v-if="nav.layout === 'center'"
                        class="hidden items-center gap-6 @3xl:flex"
                        aria-label="More pages"
                    >
                        <SiteLink
                            v-for="page in right"
                            :key="page.key"
                            :to="page.key"
                            :class="linkClass"
                            >{{ page.label }}</SiteLink
                        >
                    </nav>
                    <SiteLink
                        v-if="nav.button && site.ctaPage.value"
                        :to="site.ctaPage.value"
                        class="hidden shrink-0 px-4 py-2 text-sm font-semibold text-white shadow-sm transition hover:brightness-110 @xl:inline-flex"
                        :class="site.theme.value.button"
                        :style="{ background: 'var(--site-primary)' }"
                        >{{ content.hero.cta_label }}</SiteLink
                    >
                    <button
                        type="button"
                        class="inline-flex size-10 items-center justify-center rounded-lg @3xl:hidden"
                        :aria-expanded="open"
                        aria-label="Menu"
                        @click="open = !open"
                    >
                        <X v-if="open" class="size-5" />
                        <Menu v-else class="size-5" />
                    </button>
                </div>
            </div>

            <!-- Phones -->
            <nav
                v-if="open"
                class="mt-3 grid gap-1 border-t pt-3 @3xl:hidden"
                :class="site.theme.value.line"
                aria-label="Pages"
            >
                <SiteLink
                    v-for="page in site.pages.value"
                    :key="page.key"
                    :to="page.key"
                    class="rounded-lg px-3 py-2.5 text-sm font-medium opacity-80 data-[active=true]:bg-[var(--site-primary)] data-[active=true]:text-white data-[active=true]:opacity-100"
                    @click="open = false"
                    >{{ page.label }}</SiteLink
                >
            </nav>
        </div>
    </header>
</template>
