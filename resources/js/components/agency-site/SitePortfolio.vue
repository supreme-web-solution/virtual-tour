<script setup lang="ts">
import { ArrowUpRight, Orbit } from '@lucide/vue';
import { computed } from 'vue';
import { useSite } from '@/components/agency-site/context';
import SiteHeading from '@/components/agency-site/SiteHeading.vue';
import SiteSection from '@/components/agency-site/SiteSection.vue';
import SiteSeeAll from '@/components/agency-site/SiteSeeAll.vue';

/**
 * The agency's published public tours: an even grid, one large tour with the
 * rest below, or a swipeable strip.
 */
const props = defineProps<{
    compact?: boolean;
    alt?: boolean;
    headless?: boolean;
}>();

const site = useSite();
const content = computed(() => site.site.value.content.portfolio);
const layout = computed(() => site.variant('portfolio'));
const theme = computed(() => site.theme.value);
const tours = computed(() =>
    props.compact ? site.site.value.tours.slice(0, 3) : site.site.value.tours,
);
const galleryUrl = computed(() => site.site.value.gallery_url);
</script>

<template>
    <SiteSection name="portfolio" :alt="alt" :headless="headless">
        <SiteHeading
            v-if="!headless"
            :title="content.title"
            :intro="content.intro"
            eyebrow="Gallery"
        />

        <p v-if="tours.length === 0" class="mt-8 text-sm" :class="theme.muted">
            Published public tours will appear here.
        </p>

        <div
            v-else
            :class="[
                headless ? '' : 'mt-10',
                layout === 'carousel'
                    ? '-mx-5 flex snap-x snap-mandatory gap-5 overflow-x-auto px-5 pb-4'
                    : 'grid gap-6 @2xl:grid-cols-2 @5xl:grid-cols-3',
            ]"
        >
            <a
                v-for="(tour, index) in tours"
                :key="tour.id"
                :href="site.editing.value ? undefined : tour.url"
                target="_blank"
                rel="noopener"
                class="group overflow-hidden transition hover:-translate-y-0.5"
                :class="[
                    theme.card,
                    layout === 'carousel'
                        ? 'w-[min(82%,22rem)] shrink-0 snap-start'
                        : '',
                    layout === 'feature' && index === 0
                        ? '@2xl:col-span-2 @3xl:grid @3xl:grid-cols-[1.6fr_1fr] @5xl:col-span-3'
                        : '',
                ]"
            >
                <div
                    class="relative overflow-hidden"
                    :class="
                        layout === 'feature' && index === 0
                            ? 'aspect-[16/9] @3xl:aspect-auto @3xl:min-h-[20rem]'
                            : 'aspect-[4/3]'
                    "
                >
                    <img
                        v-if="tour.cover_url"
                        :src="tour.cover_url"
                        :alt="tour.title"
                        class="size-full object-cover transition duration-500 group-hover:scale-105"
                        loading="lazy"
                    />
                    <div
                        v-else
                        class="flex size-full items-center justify-center"
                        :style="{
                            background:
                                'linear-gradient(135deg, var(--site-primary), var(--site-secondary))',
                        }"
                    >
                        <Orbit class="size-10 text-white/60" />
                    </div>
                    <span
                        class="absolute top-3 left-3 inline-flex items-center gap-1 rounded-full bg-black/55 px-2.5 py-1 text-xs font-semibold text-white backdrop-blur"
                    >
                        <Orbit class="size-3" /> {{ tour.scenes_count }}
                        {{ tour.scenes_count === 1 ? 'scene' : 'scenes' }}
                    </span>
                </div>
                <div class="flex flex-col justify-center gap-1.5 p-5">
                    <h3
                        class="flex items-start justify-between gap-2 font-semibold"
                        :class="
                            layout === 'feature' && index === 0
                                ? 'text-2xl'
                                : 'text-lg'
                        "
                    >
                        {{ tour.title }}
                        <ArrowUpRight
                            class="mt-1 size-4 shrink-0 opacity-0 transition group-hover:opacity-100"
                        />
                    </h3>
                    <p
                        v-if="tour.location"
                        class="text-sm"
                        :class="theme.muted"
                    >
                        {{ tour.location }}
                    </p>
                    <p
                        v-if="
                            tour.description &&
                            layout === 'feature' &&
                            index === 0
                        "
                        class="pt-2 leading-relaxed"
                        :class="theme.muted"
                    >
                        {{ tour.description }}
                    </p>
                </div>
            </a>
        </div>

        <SiteSeeAll
            v-if="compact && tours.length"
            to="gallery"
            label="See every tour"
        />
        <p
            v-else-if="!compact && galleryUrl && !site.editing.value"
            class="mt-8"
        >
            <a
                :href="galleryUrl"
                class="text-sm font-semibold underline-offset-4 hover:underline"
                :style="{ color: 'var(--site-primary)' }"
                >Browse the full tour gallery</a
            >
        </p>
    </SiteSection>
</template>
