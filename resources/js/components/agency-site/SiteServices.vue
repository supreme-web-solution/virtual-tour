<script setup lang="ts">
import {
    CloudUpload,
    MousePointerClick,
    Orbit,
    Palette,
    Layers,
    Radio,
} from '@lucide/vue';
import { computed } from 'vue';
import { useSite } from '@/components/agency-site/context';
import SiteHeading from '@/components/agency-site/SiteHeading.vue';
import SiteSection from '@/components/agency-site/SiteSection.vue';
import SiteSeeAll from '@/components/agency-site/SiteSeeAll.vue';

/**
 * What the agency offers, as cards, numbered rows, coloured tiles or a
 * spotlight. On the home page it shows the first few and links to the page.
 */
const props = defineProps<{
    compact?: boolean;
    alt?: boolean;
    headless?: boolean;
}>();

const site = useSite();
const content = computed(() => site.site.value.content.services);
const layout = computed(() => site.variant('services'));
const theme = computed(() => site.theme.value);
const items = computed(() =>
    props.compact ? content.value.items.slice(0, 4) : content.value.items,
);
const icons = [Orbit, MousePointerClick, Palette, CloudUpload, Layers, Radio];
</script>

<template>
    <SiteSection name="services" :alt="alt" :headless="headless">
        <SiteHeading
            v-if="!headless"
            :title="content.title"
            :intro="content.intro"
            eyebrow="What we do"
        />

        <!-- Cards -->
        <div
            v-if="layout === 'cards'"
            class="grid gap-5 @2xl:grid-cols-2 @5xl:grid-cols-3"
            :class="headless ? '' : 'mt-10'"
        >
            <article
                v-for="(item, index) in items"
                :key="index"
                class="space-y-3 p-6"
                :class="theme.card"
            >
                <span
                    class="flex size-11 items-center justify-center text-white"
                    :class="theme.button === 'rounded-none' ? '' : 'rounded-xl'"
                    :style="{ background: 'var(--site-primary)' }"
                >
                    <component
                        :is="icons[index % icons.length]"
                        class="size-5"
                    />
                </span>
                <h3 class="text-lg font-semibold">{{ item.title }}</h3>
                <p
                    v-if="item.description"
                    class="text-sm leading-relaxed"
                    :class="theme.muted"
                >
                    {{ item.description }}
                </p>
            </article>
        </div>

        <!-- Numbered rows -->
        <ol
            v-else-if="layout === 'rows'"
            class="divide-y"
            :class="[theme.line, headless ? '' : 'mt-10']"
        >
            <li
                v-for="(item, index) in items"
                :key="index"
                class="grid gap-3 py-6 @3xl:grid-cols-[5rem_1fr_1.4fr] @3xl:items-baseline"
            >
                <span
                    class="text-3xl font-light tabular-nums"
                    :style="{ color: 'var(--site-accent)' }"
                    >{{ String(index + 1).padStart(2, '0') }}</span
                >
                <h3 class="text-xl" :class="theme.heading">{{ item.title }}</h3>
                <p class="leading-relaxed" :class="theme.muted">
                    {{ item.description }}
                </p>
            </li>
        </ol>

        <!-- Coloured tiles -->
        <div
            v-else-if="layout === 'tiles'"
            class="grid gap-4 @2xl:grid-cols-2"
            :class="headless ? '' : 'mt-10'"
        >
            <article
                v-for="(item, index) in items"
                :key="index"
                class="flex gap-4 p-6"
                :class="theme.card"
                :style="{
                    background: `color-mix(in srgb, var(${index % 2 ? '--site-accent' : '--site-primary'}) 10%, transparent)`,
                }"
            >
                <span
                    class="flex size-12 shrink-0 items-center justify-center text-white"
                    :class="
                        theme.button === 'rounded-none' ? '' : 'rounded-2xl'
                    "
                    :style="{
                        background: `var(${index % 2 ? '--site-accent' : '--site-primary'})`,
                    }"
                >
                    <component
                        :is="icons[index % icons.length]"
                        class="size-5"
                    />
                </span>
                <div class="space-y-1.5">
                    <h3 class="text-lg font-semibold">{{ item.title }}</h3>
                    <p class="text-sm leading-relaxed" :class="theme.muted">
                        {{ item.description }}
                    </p>
                </div>
            </article>
        </div>

        <!-- One big service, the rest smaller -->
        <div
            v-else
            class="grid gap-5 @4xl:grid-cols-[1.3fr_1fr]"
            :class="headless ? '' : 'mt-10'"
        >
            <article
                v-if="items[0]"
                class="flex flex-col justify-end gap-3 p-8 text-white @4xl:row-span-3 @4xl:min-h-[22rem]"
                :class="theme.button === 'rounded-none' ? '' : 'rounded-3xl'"
                :style="{
                    background:
                        'linear-gradient(145deg, var(--site-primary), var(--site-secondary))',
                }"
            >
                <Orbit class="size-10 opacity-80" />
                <h3 class="text-2xl font-semibold">{{ items[0].title }}</h3>
                <p class="max-w-md leading-relaxed text-white/80">
                    {{ items[0].description }}
                </p>
            </article>
            <article
                v-for="(item, index) in items.slice(1)"
                :key="index"
                class="space-y-1.5 p-5"
                :class="theme.card"
            >
                <h3 class="font-semibold">{{ item.title }}</h3>
                <p class="text-sm leading-relaxed" :class="theme.muted">
                    {{ item.description }}
                </p>
            </article>
        </div>

        <SiteSeeAll v-if="compact" to="services" label="See all services" />
    </SiteSection>
</template>
