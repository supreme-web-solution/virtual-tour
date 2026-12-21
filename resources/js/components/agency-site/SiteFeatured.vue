<script setup lang="ts">
import { ArrowRight, Orbit } from '@lucide/vue';
import { computed } from 'vue';
import { useSite } from '@/components/agency-site/context';
import SiteHeading from '@/components/agency-site/SiteHeading.vue';
import SiteSection from '@/components/agency-site/SiteSection.vue';
import SiteSeeAll from '@/components/agency-site/SiteSeeAll.vue';

/**
 * Up to three tours the agency chose to show off. Each opens the live 360° tour.
 */
defineProps<{ compact?: boolean; alt?: boolean; headless?: boolean }>();

const site = useSite();
const content = computed(() => site.site.value.content.featured);
const layout = computed(() => site.variant('featured'));
const theme = computed(() => site.theme.value);
const tours = computed(() => site.site.value.featured_tours);

// One tour gets a wide card, two share the row, three follow the chosen layout.
const mode = computed<'solo' | 'pair' | 'spotlight' | 'cards'>(() => {
    if (tours.value.length === 1) {
        return 'solo';
    }

    if (tours.value.length === 2) {
        return 'pair';
    }

    return layout.value === 'spotlight' ? 'spotlight' : 'cards';
});
</script>

<template>
    <SiteSection name="featured" :alt="alt" :headless="headless">
        <SiteHeading
            :title="content.title"
            :intro="content.intro"
            eyebrow="Explore in 360°"
        />

        <p v-if="tours.length === 0" class="mt-8 text-sm" :class="theme.muted">
            Published public tours will appear here.
        </p>

        <div
            v-else
            class="mt-10 grid gap-6"
            :class="{
                '@3xl:grid-cols-2 @3xl:grid-rows-2': mode === 'spotlight',
                '@2xl:grid-cols-2': mode === 'pair',
                '@2xl:grid-cols-2 @5xl:grid-cols-3': mode === 'cards',
            }"
        >
            <a
                v-for="(tour, index) in tours"
                :key="tour.id"
                :href="site.editing.value ? undefined : tour.url"
                target="_blank"
                rel="noopener"
                class="group flex flex-col overflow-hidden transition hover:-translate-y-0.5"
                :class="[
                    theme.card,
                    mode === 'spotlight' && index === 0
                        ? '@3xl:row-span-2'
                        : '',
                    mode === 'solo'
                        ? '@3xl:grid @3xl:grid-cols-[1.4fr_1fr]'
                        : '',
                ]"
            >
                <div
                    class="relative overflow-hidden"
                    :class="
                        mode === 'spotlight' && index === 0
                            ? 'aspect-[4/3] @3xl:aspect-auto @3xl:min-h-0 @3xl:flex-1'
                            : mode === 'solo'
                              ? 'aspect-[16/10] @3xl:aspect-auto @3xl:min-h-[20rem]'
                              : 'aspect-[16/10]'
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
                        class="flex size-full min-h-40 items-center justify-center"
                        :style="{
                            background:
                                'linear-gradient(135deg, var(--site-primary), var(--site-secondary))',
                        }"
                    >
                        <Orbit class="size-10 text-white/60" />
                    </div>
                    <span
                        class="absolute inset-0 m-auto flex size-14 items-center justify-center rounded-full bg-white/30 text-white opacity-90 backdrop-blur transition group-hover:scale-110"
                    >
                        <Orbit class="size-7" />
                    </span>
                </div>
                <div
                    class="space-y-1.5 p-5"
                    :class="
                        mode === 'solo'
                            ? '@3xl:flex @3xl:flex-col @3xl:justify-center @3xl:p-8'
                            : ''
                    "
                >
                    <h3
                        class="font-semibold"
                        :class="
                            mode === 'solo'
                                ? 'text-xl @3xl:text-2xl'
                                : 'text-lg'
                        "
                    >
                        {{ tour.title }}
                    </h3>
                    <p
                        v-if="tour.description || tour.location"
                        class="text-sm"
                        :class="[
                            theme.muted,
                            mode === 'solo'
                                ? 'line-clamp-4 @3xl:text-base'
                                : 'line-clamp-2',
                        ]"
                    >
                        {{ tour.description || tour.location }}
                    </p>
                    <div class="flex items-center justify-between pt-2 text-sm">
                        <span :class="theme.muted"
                            >{{ tour.scenes_count }}
                            {{
                                tour.scenes_count === 1 ? 'scene' : 'scenes'
                            }}</span
                        >
                        <span
                            class="inline-flex items-center gap-1 font-semibold"
                            :style="{ color: 'var(--site-primary)' }"
                            >Explore in 360° <ArrowRight class="size-3.5"
                        /></span>
                    </div>
                </div>
            </a>
        </div>

        <SiteSeeAll
            v-if="compact && tours.length && site.hasPage('gallery')"
            to="gallery"
            label="Open the gallery"
        />
    </SiteSection>
</template>
