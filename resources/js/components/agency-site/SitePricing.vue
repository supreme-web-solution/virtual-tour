<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { Check } from '@lucide/vue';
import { computed } from 'vue';
import { useSite } from '@/components/agency-site/context';
import SiteHeading from '@/components/agency-site/SiteHeading.vue';
import SiteSection from '@/components/agency-site/SiteSection.vue';
import SiteSeeAll from '@/components/agency-site/SiteSeeAll.vue';
import type { SitePackage } from '@/components/agency-site/types';
import { formatMoney } from '@/lib/format';

/**
 * The agency's active packages, as cards or a simple list. Choosing one takes
 * the visitor to the booking form with the package already mentioned.
 */
const props = defineProps<{
    compact?: boolean;
    alt?: boolean;
    headless?: boolean;
}>();

const site = useSite();
const content = computed(() => site.site.value.content.pricing);
const layout = computed(() => site.variant('pricing'));
const theme = computed(() => site.theme.value);
const packages = computed(() =>
    props.compact
        ? site.site.value.packages.slice(0, 3)
        : site.site.value.packages,
);

function features(item: SitePackage): string[] {
    return [
        item.scenes ? `Up to ${item.scenes} 360° scenes` : null,
        item.includes_hotspots ? 'Interactive hotspots' : null,
        item.includes_floor_plan ? 'Floor plan' : null,
        item.includes_branding ? 'Your branding on the tour' : null,
        item.delivery_days ? `Delivered in ${item.delivery_days} days` : null,
        item.hosting_months
            ? `${item.hosting_months} ${item.hosting_months === 1 ? 'month' : 'months'} of hosting included`
            : null,
        ...item.add_ons.map(
            (addOn) =>
                `Add-on: ${addOn.name} (${formatMoney(addOn.price_cents, item.currency)})`,
        ),
    ].filter((feature): feature is string => feature !== null);
}

const choose = (item: SitePackage) =>
    site.ctaPage.value
        ? `${site.hrefFor(site.ctaPage.value)}?package=${encodeURIComponent(item.name)}`
        : null;

const button = computed(() => [
    'inline-flex w-full items-center justify-center px-5 py-2.5 text-sm font-semibold text-white transition hover:brightness-110',
    theme.value.button,
]);
</script>

<template>
    <SiteSection name="pricing" :alt="alt" :headless="headless">
        <SiteHeading
            v-if="!headless"
            :title="content.title"
            :intro="content.intro"
            eyebrow="Pricing"
        />

        <p
            v-if="packages.length === 0"
            class="mt-8 text-sm"
            :class="theme.muted"
        >
            Your active packages will appear here.
        </p>

        <!-- Cards -->
        <div
            v-else-if="layout === 'cards'"
            class="grid gap-6 @3xl:grid-cols-2 @5xl:grid-cols-3"
            :class="headless ? '' : 'mt-10'"
        >
            <article
                v-for="item in packages"
                :key="item.id"
                class="relative flex flex-col gap-4 p-6"
                :class="[
                    theme.card,
                    item.is_featured ? 'ring-2 ring-[var(--site-primary)]' : '',
                ]"
            >
                <span
                    v-if="item.is_featured"
                    class="absolute -top-3 left-6 rounded-full px-3 py-0.5 text-xs font-semibold text-white"
                    :style="{ background: 'var(--site-primary)' }"
                    >Most popular</span
                >
                <div>
                    <h3 class="text-lg font-semibold">{{ item.name }}</h3>
                    <p
                        v-if="item.description"
                        class="mt-1 text-sm"
                        :class="theme.muted"
                    >
                        {{ item.description }}
                    </p>
                </div>
                <p class="flex items-baseline gap-1.5">
                    <span class="text-4xl font-bold tracking-tight">{{
                        formatMoney(item.price_cents, item.currency)
                    }}</span>
                    <span class="text-sm" :class="theme.muted">{{
                        item.billing_label
                    }}</span>
                </p>
                <ul class="flex-1 space-y-2 text-sm">
                    <li
                        v-for="feature in features(item)"
                        :key="feature"
                        class="flex gap-2"
                    >
                        <Check
                            class="mt-0.5 size-4 shrink-0"
                            :style="{ color: 'var(--site-accent)' }"
                        />
                        {{ feature }}
                    </li>
                </ul>
                <component
                    :is="site.editing.value || !choose(item) ? 'button' : Link"
                    v-bind="
                        site.editing.value || !choose(item)
                            ? { type: 'button' }
                            : { href: choose(item) }
                    "
                    :class="button"
                    :style="{ background: 'var(--site-primary)' }"
                    @click="
                        site.editing.value && site.ctaPage.value
                            ? site.goTo(site.ctaPage.value)
                            : undefined
                    "
                    >Choose {{ item.name }}</component
                >
            </article>
        </div>

        <!-- Simple list -->
        <div
            v-else
            class="divide-y border-y"
            :class="[theme.line, headless ? '' : 'mt-10']"
        >
            <article
                v-for="item in packages"
                :key="item.id"
                class="grid gap-4 py-7 @3xl:grid-cols-[1.2fr_1.4fr_auto] @3xl:items-center"
            >
                <div>
                    <h3 class="text-xl" :class="theme.heading">
                        {{ item.name }}
                    </h3>
                    <p
                        v-if="item.description"
                        class="mt-1 text-sm"
                        :class="theme.muted"
                    >
                        {{ item.description }}
                    </p>
                </div>
                <ul
                    class="grid gap-1 text-sm @2xl:grid-cols-2"
                    :class="theme.muted"
                >
                    <li
                        v-for="feature in features(item).slice(0, 4)"
                        :key="feature"
                        class="flex gap-2"
                    >
                        <Check
                            class="mt-0.5 size-4 shrink-0"
                            :style="{ color: 'var(--site-accent)' }"
                        />
                        {{ feature }}
                    </li>
                </ul>
                <div
                    class="flex items-center gap-4 @3xl:flex-col @3xl:items-end"
                >
                    <p class="text-2xl font-bold">
                        {{ formatMoney(item.price_cents, item.currency) }}
                        <span
                            class="text-xs font-normal"
                            :class="theme.muted"
                            >{{ item.billing_label }}</span
                        >
                    </p>
                    <component
                        :is="
                            site.editing.value || !choose(item)
                                ? 'button'
                                : Link
                        "
                        v-bind="
                            site.editing.value || !choose(item)
                                ? { type: 'button' }
                                : { href: choose(item) }
                        "
                        class="px-5 py-2 text-sm font-semibold text-white"
                        :class="theme.button"
                        :style="{ background: 'var(--site-primary)' }"
                        @click="
                            site.editing.value && site.ctaPage.value
                                ? site.goTo(site.ctaPage.value)
                                : undefined
                        "
                        >Choose</component
                    >
                </div>
            </article>
        </div>

        <SiteSeeAll
            v-if="compact && packages.length"
            to="pricing"
            label="See all packages"
        />
    </SiteSection>
</template>
