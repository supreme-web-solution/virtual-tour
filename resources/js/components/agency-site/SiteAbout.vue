<script setup lang="ts">
import { Orbit } from '@lucide/vue';
import { computed } from 'vue';
import { useSite } from '@/components/agency-site/context';
import SiteHeading from '@/components/agency-site/SiteHeading.vue';
import SiteSection from '@/components/agency-site/SiteSection.vue';
import SiteSeeAll from '@/components/agency-site/SiteSeeAll.vue';

/**
 * Who the agency is: words beside a colour panel, centered, or a colour band.
 */
const props = defineProps<{
    compact?: boolean;
    alt?: boolean;
    headless?: boolean;
}>();

const site = useSite();
const content = computed(() => site.site.value.content.about);
const layout = computed(() => site.variant('about'));
const theme = computed(() => site.theme.value);
const body = computed(() => {
    const text = content.value.body ?? '';

    return props.compact && text.length > 320
        ? `${text.slice(0, 320).replace(/\s+\S*$/, '')}…`
        : text;
});
const brand = computed(() => site.site.value.brand);
const facts = computed(() => [
    {
        value: String(site.site.value.tours.length || '360°'),
        label: site.site.value.tours.length
            ? 'Tours published'
            : 'Virtual tours',
    },
    {
        value: String(site.site.value.markets.length || '1'),
        label:
            site.site.value.markets.length === 1
                ? 'Industry served'
                : 'Industries served',
    },
    ...(site.site.value.contact.location
        ? [
              {
                  value: site.site.value.contact.location.split(',')[0],
                  label: 'Based in',
              },
          ]
        : []),
]);
</script>

<template>
    <SiteSection name="about" :alt="alt">
        <!-- Words beside a colour panel -->
        <div
            v-if="layout === 'split'"
            class="grid items-center gap-10 @3xl:grid-cols-[1.2fr_1fr]"
        >
            <div class="space-y-5">
                <SiteHeading :title="content.title" eyebrow="About us" />
                <p
                    class="text-lg leading-relaxed whitespace-pre-line"
                    :class="theme.muted"
                >
                    {{ body }}
                </p>
            </div>
            <div
                class="grid gap-4 p-8 text-white"
                :class="theme.button === 'rounded-none' ? '' : 'rounded-3xl'"
                :style="{
                    background:
                        'linear-gradient(145deg, var(--site-primary), var(--site-secondary))',
                }"
            >
                <Orbit class="size-8 opacity-80" />
                <div
                    v-for="fact in facts"
                    :key="fact.label"
                    class="flex items-baseline justify-between gap-4 border-t border-white/20 pt-3"
                >
                    <span class="text-sm text-white/75">{{ fact.label }}</span>
                    <span class="text-2xl font-semibold">{{ fact.value }}</span>
                </div>
            </div>
        </div>

        <!-- Centered and narrow -->
        <div
            v-else-if="layout === 'centered'"
            class="mx-auto max-w-2xl space-y-5 text-center"
        >
            <SiteHeading :title="content.title" eyebrow="About us" center />
            <p
                class="text-lg leading-relaxed whitespace-pre-line"
                :class="theme.muted"
            >
                {{ body }}
            </p>
            <p
                class="pt-2 text-sm font-semibold"
                :style="{ color: 'var(--site-accent)' }"
            >
                {{ brand.name }}
            </p>
        </div>

        <!-- Full colour band -->
        <div v-else class="-mx-5 px-5 py-4 @3xl:mx-0 @3xl:px-0">
            <div
                class="mx-auto grid max-w-4xl gap-6 p-8 text-white @3xl:grid-cols-[1fr_1.4fr] @3xl:p-12"
                :class="theme.button === 'rounded-none' ? '' : 'rounded-3xl'"
                :style="{
                    background:
                        'linear-gradient(145deg, var(--site-primary), var(--site-secondary))',
                }"
            >
                <h2 class="text-3xl @3xl:text-4xl" :class="theme.heading">
                    {{ content.title }}
                </h2>
                <p class="leading-relaxed whitespace-pre-line text-white/85">
                    {{ body }}
                </p>
            </div>
        </div>

        <SiteSeeAll v-if="compact" to="about" label="More about us" />
    </SiteSection>
</template>
