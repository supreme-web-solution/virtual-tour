<script setup lang="ts">
import { computed } from 'vue';
import { useSite } from '@/components/agency-site/context';
import SiteHeading from '@/components/agency-site/SiteHeading.vue';
import SiteSection from '@/components/agency-site/SiteSection.vue';

/**
 * The kinds of business the agency works with, from its agency details.
 */
defineProps<{ alt?: boolean }>();

const site = useSite();
const content = computed(() => site.site.value.content.industries);
const markets = computed(() => site.site.value.markets);
const layout = computed(() => site.variant('industries'));
const theme = computed(() => site.theme.value);
</script>

<template>
    <SiteSection name="industries" :alt="alt">
        <SiteHeading
            :title="content.title"
            :intro="content.intro"
            eyebrow="Who we work with"
        />

        <div v-if="layout === 'chips'" class="mt-8 flex flex-wrap gap-3">
            <span
                v-for="market in markets"
                :key="market.value"
                class="px-5 py-2.5 text-sm font-medium"
                :class="theme.chip"
                >{{ market.label }}</span
            >
        </div>

        <div
            v-else-if="layout === 'strip'"
            class="mt-8 grid divide-y border-y @3xl:auto-cols-fr @3xl:grid-flow-col @3xl:divide-x @3xl:divide-y-0"
            :class="theme.line"
        >
            <div
                v-for="market in markets"
                :key="market.value"
                class="px-5 py-6"
            >
                <p class="text-lg font-semibold" :class="theme.heading">
                    {{ market.label }}
                </p>
                <p class="mt-1 text-sm" :class="theme.muted">
                    {{ market.pitch }}
                </p>
            </div>
        </div>

        <div v-else class="mt-10 grid gap-5 @2xl:grid-cols-2 @5xl:grid-cols-3">
            <article
                v-for="market in markets"
                :key="market.value"
                class="space-y-2 p-6"
                :class="theme.card"
            >
                <span
                    class="block h-1 w-10 rounded-full"
                    :style="{ background: 'var(--site-accent)' }"
                />
                <h3 class="text-lg font-semibold">{{ market.label }}</h3>
                <p class="text-sm leading-relaxed" :class="theme.muted">
                    {{ market.pitch }}
                </p>
            </article>
        </div>
    </SiteSection>
</template>
