<script setup lang="ts">
import { ArrowRight, Orbit, Smartphone, Sparkles, Link2 } from '@lucide/vue';
import { computed } from 'vue';
import { useSite } from '@/components/agency-site/context';
import SiteLink from '@/components/agency-site/SiteLink.vue';

/**
 * The banner at the top of the home page, in one of four layouts.
 */
const site = useSite();

const data = computed(() => site.site.value);
const hero = computed(() => data.value.content.hero);
const layout = computed(() => site.variant('hero'));
const theme = computed(() => site.theme.value);
const hasWork = computed(() => site.hasPage('gallery'));

const wash =
    'radial-gradient(circle at 20% 20%, var(--site-primary), var(--site-secondary) 70%)';

const highlights = [
    { icon: Smartphone, text: 'Opens on any phone or computer' },
    { icon: Sparkles, text: 'Your logo and colours on every tour' },
    { icon: Link2, text: 'Share it with one link or embed it' },
];
</script>

<template>
    <section id="site-top" v-bind="site.part('hero')">
        <!-- Full photo with the headline on it -->
        <div
            v-if="layout === 'immersive'"
            class="relative isolate flex min-h-[32rem] items-end overflow-hidden @3xl:min-h-[40rem]"
        >
            <img
                v-if="data.banner_url"
                :src="data.banner_url"
                alt=""
                class="absolute inset-0 -z-20 size-full object-cover"
            />
            <div
                v-else
                class="absolute inset-0 -z-20"
                :style="{ background: wash }"
            />
            <div
                class="absolute inset-0 -z-10 bg-gradient-to-t from-black/85 via-black/45 to-black/15"
            />
            <div
                class="mx-auto w-full max-w-6xl space-y-6 px-5 pt-28 pb-14 text-white @3xl:pb-20"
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
                    {{ hero.headline }}
                </h1>
                <p
                    v-if="hero.subheadline"
                    class="max-w-2xl text-lg text-white/85"
                >
                    {{ hero.subheadline }}
                </p>
                <div class="flex flex-wrap gap-3">
                    <SiteLink
                        v-if="site.ctaPage.value"
                        :to="site.ctaPage.value"
                        class="inline-flex items-center gap-2 px-6 py-3 font-semibold text-white shadow-lg transition hover:brightness-110"
                        :class="theme.button"
                        :style="{ background: 'var(--site-primary)' }"
                        >{{ hero.cta_label }} <ArrowRight class="size-4"
                    /></SiteLink>
                    <SiteLink
                        v-if="hasWork"
                        to="gallery"
                        class="inline-flex items-center gap-2 bg-white/10 px-6 py-3 font-semibold text-white ring-1 ring-white/30 backdrop-blur transition hover:bg-white/20"
                        :class="theme.button"
                        >See our work</SiteLink
                    >
                </div>
            </div>
        </div>

        <!-- Headline beside a framed photo -->
        <div
            v-else-if="layout === 'split'"
            class="mx-auto grid max-w-6xl items-center gap-10 px-5 py-14 @3xl:grid-cols-2 @3xl:py-24"
        >
            <div class="space-y-6">
                <p
                    :class="theme.eyebrow"
                    :style="{ color: 'var(--site-accent)' }"
                >
                    360° virtual tours
                </p>
                <h1
                    class="text-4xl leading-tight @3xl:text-5xl"
                    :class="theme.heading"
                >
                    {{ hero.headline }}
                </h1>
                <p v-if="hero.subheadline" class="text-lg" :class="theme.muted">
                    {{ hero.subheadline }}
                </p>
                <div class="flex flex-wrap gap-3">
                    <SiteLink
                        v-if="site.ctaPage.value"
                        :to="site.ctaPage.value"
                        class="inline-flex items-center gap-2 px-6 py-3 font-semibold text-white"
                        :class="theme.button"
                        :style="{ background: 'var(--site-primary)' }"
                        >{{ hero.cta_label }} <ArrowRight class="size-4"
                    /></SiteLink>
                    <SiteLink
                        v-if="hasWork"
                        to="gallery"
                        class="inline-flex items-center gap-2 border px-6 py-3 font-semibold"
                        :class="theme.button"
                        :style="{
                            borderColor: 'var(--site-accent)',
                            color: 'var(--site-accent)',
                        }"
                        >See our work</SiteLink
                    >
                </div>
            </div>
            <div class="relative">
                <div
                    class="aspect-[4/3] overflow-hidden shadow-2xl"
                    :class="
                        theme.button === 'rounded-none' ? '' : 'rounded-3xl'
                    "
                >
                    <img
                        v-if="data.banner_url"
                        :src="data.banner_url"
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
                <span
                    class="absolute -bottom-3 left-5 inline-flex items-center gap-1.5 px-3 py-1.5 text-xs font-semibold text-white shadow-lg"
                    :class="theme.button"
                    :style="{ background: 'var(--site-primary)' }"
                    ><Orbit class="size-3.5" /> 360° tour</span
                >
            </div>
        </div>

        <!-- Centered headline above a wide photo -->
        <div v-else-if="layout === 'centered'" class="px-5 pt-16 @3xl:pt-24">
            <div class="mx-auto max-w-3xl space-y-6 text-center">
                <p
                    :class="theme.eyebrow"
                    :style="{ color: 'var(--site-accent)' }"
                >
                    360° virtual tours
                </p>
                <h1
                    class="text-4xl leading-[1.08] @3xl:text-6xl"
                    :class="theme.heading"
                >
                    {{ hero.headline }}
                </h1>
                <p v-if="hero.subheadline" class="text-lg" :class="theme.muted">
                    {{ hero.subheadline }}
                </p>
                <div class="flex flex-wrap justify-center gap-3">
                    <SiteLink
                        v-if="site.ctaPage.value"
                        :to="site.ctaPage.value"
                        class="inline-flex items-center gap-2 px-6 py-3 font-semibold text-white shadow-lg"
                        :class="theme.button"
                        :style="{ background: 'var(--site-primary)' }"
                        >{{ hero.cta_label }} <ArrowRight class="size-4"
                    /></SiteLink>
                    <SiteLink
                        v-if="hasWork"
                        to="gallery"
                        class="inline-flex items-center gap-2 border px-6 py-3 font-semibold"
                        :class="[theme.button, theme.line]"
                        >See our work</SiteLink
                    >
                </div>
            </div>
            <div
                class="mx-auto mt-12 aspect-[21/9] max-w-6xl overflow-hidden shadow-2xl"
                :class="theme.button === 'rounded-none' ? '' : 'rounded-3xl'"
            >
                <img
                    v-if="data.banner_url"
                    :src="data.banner_url"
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

        <!-- Headline with a tour preview and highlights -->
        <div
            v-else
            class="relative isolate overflow-hidden px-5 py-14 @3xl:py-24"
        >
            <div
                class="absolute -top-32 -right-24 -z-10 size-[28rem] rounded-full opacity-30 blur-3xl"
                :style="{ background: 'var(--site-primary)' }"
            />
            <div
                class="mx-auto grid max-w-6xl items-center gap-12 @3xl:grid-cols-[1.05fr_1fr]"
            >
                <div class="space-y-6">
                    <p
                        :class="theme.eyebrow"
                        :style="{ color: 'var(--site-accent)' }"
                    >
                        360° virtual tours
                    </p>
                    <h1
                        class="text-4xl leading-[1.05] @3xl:text-6xl"
                        :class="theme.heading"
                    >
                        {{ hero.headline }}
                    </h1>
                    <p
                        v-if="hero.subheadline"
                        class="text-lg"
                        :class="theme.muted"
                    >
                        {{ hero.subheadline }}
                    </p>
                    <div class="flex flex-wrap gap-3">
                        <SiteLink
                            v-if="site.ctaPage.value"
                            :to="site.ctaPage.value"
                            class="inline-flex items-center gap-2 px-6 py-3 font-semibold text-white shadow-lg"
                            :class="theme.button"
                            :style="{ background: 'var(--site-primary)' }"
                            >{{ hero.cta_label }} <ArrowRight class="size-4"
                        /></SiteLink>
                        <SiteLink
                            v-if="hasWork"
                            to="gallery"
                            class="inline-flex items-center gap-2 px-6 py-3 font-semibold"
                            :class="[theme.button, theme.chip]"
                            >See our work</SiteLink
                        >
                    </div>
                    <ul class="grid gap-2.5 pt-2 text-sm" :class="theme.muted">
                        <li
                            v-for="item in highlights"
                            :key="item.text"
                            class="flex items-center gap-2.5"
                        >
                            <component
                                :is="item.icon"
                                class="size-4 shrink-0"
                                :style="{ color: 'var(--site-accent)' }"
                            />
                            {{ item.text }}
                        </li>
                    </ul>
                </div>

                <!-- A tour window: the photo, hotspots and a 360° badge -->
                <div class="relative">
                    <div
                        class="overflow-hidden p-2 shadow-2xl ring-1 ring-black/10"
                        :class="[theme.card, 'rounded-[1.75rem]']"
                    >
                        <div
                            class="relative aspect-[4/3] overflow-hidden rounded-[1.25rem]"
                        >
                            <img
                                v-if="data.banner_url"
                                :src="data.banner_url"
                                alt=""
                                class="size-full object-cover"
                            />
                            <div
                                v-else
                                class="size-full"
                                :style="{ background: wash }"
                            />
                            <div
                                class="absolute inset-0 bg-gradient-to-t from-black/50 via-transparent to-black/10"
                            />
                            <span
                                v-for="dot in [
                                    { top: '38%', left: '28%' },
                                    { top: '58%', left: '62%' },
                                    { top: '30%', left: '74%' },
                                ]"
                                :key="dot.top"
                                class="absolute flex size-5 -translate-x-1/2 -translate-y-1/2 items-center justify-center"
                                :style="dot"
                            >
                                <span
                                    class="absolute size-5 rounded-full bg-white/60 motion-safe:animate-ping"
                                />
                                <span
                                    class="relative size-2.5 rounded-full bg-white shadow"
                                />
                            </span>
                            <span
                                class="absolute top-3 left-3 inline-flex items-center gap-1.5 rounded-full bg-black/55 px-3 py-1 text-xs font-semibold text-white backdrop-blur"
                            >
                                <Orbit class="size-3.5" /> 360°
                            </span>
                            <span
                                class="absolute right-3 bottom-3 rounded-full bg-white/90 px-3 py-1 text-xs font-medium text-slate-800"
                            >
                                Drag to look around
                            </span>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </section>
</template>
