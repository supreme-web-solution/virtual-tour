<script setup lang="ts">
import { ArrowRight } from '@lucide/vue';
import { computed } from 'vue';
import { useSite } from '@/components/agency-site/context';
import SiteLink from '@/components/agency-site/SiteLink.vue';

/**
 * The closing banner at the bottom of each page, leading to the booking form.
 */
const site = useSite();
const content = computed(() => site.site.value.content.cta);
const layout = computed(() => site.variant('cta'));
const theme = computed(() => site.theme.value);
const banner = computed(() => site.site.value.banner_url);
const wash =
    'linear-gradient(135deg, var(--site-primary), var(--site-secondary))';
const round = computed(() =>
    theme.value.button === 'rounded-none' ? '' : 'rounded-3xl',
);
</script>

<template>
    <section
        id="site-cta"
        class="px-5 py-12 @3xl:py-16"
        v-bind="site.part('cta')"
    >
        <!-- Brand colour -->
        <div
            v-if="layout === 'solid'"
            class="mx-auto flex max-w-6xl flex-col items-start gap-6 p-8 text-white @3xl:flex-row @3xl:items-center @3xl:justify-between @3xl:p-12"
            :class="round"
            :style="{ background: wash }"
        >
            <div class="max-w-xl space-y-2">
                <h2 class="text-2xl @3xl:text-3xl" :class="theme.heading">
                    {{ content.title }}
                </h2>
                <p v-if="content.body" class="text-white/80">
                    {{ content.body }}
                </p>
            </div>
            <SiteLink
                v-if="site.ctaPage.value"
                :to="site.ctaPage.value"
                class="inline-flex shrink-0 items-center gap-2 bg-white px-6 py-3 font-semibold text-slate-900 transition hover:brightness-95"
                :class="theme.button"
                >{{ content.button_label }} <ArrowRight class="size-4"
            /></SiteLink>
        </div>

        <!-- Over a photo -->
        <div
            v-else-if="layout === 'photo'"
            class="relative isolate mx-auto flex max-w-6xl flex-col items-center gap-5 overflow-hidden px-8 py-16 text-center text-white"
            :class="round"
        >
            <img
                v-if="banner"
                :src="banner"
                alt=""
                class="absolute inset-0 -z-20 size-full object-cover"
            />
            <div
                v-else
                class="absolute inset-0 -z-20"
                :style="{ background: wash }"
            />
            <div class="absolute inset-0 -z-10 bg-black/55" />
            <h2 class="max-w-2xl text-3xl @3xl:text-4xl" :class="theme.heading">
                {{ content.title }}
            </h2>
            <p v-if="content.body" class="max-w-xl text-white/85">
                {{ content.body }}
            </p>
            <SiteLink
                v-if="site.ctaPage.value"
                :to="site.ctaPage.value"
                class="inline-flex items-center gap-2 px-7 py-3 font-semibold text-white"
                :class="theme.button"
                :style="{ background: 'var(--site-primary)' }"
                >{{ content.button_label }} <ArrowRight class="size-4"
            /></SiteLink>
        </div>

        <!-- Text with a button panel -->
        <div
            v-else-if="layout === 'split'"
            class="mx-auto grid max-w-6xl overflow-hidden @3xl:grid-cols-[1.4fr_1fr]"
            :class="[theme.card, round]"
        >
            <div class="space-y-2 p-8 @3xl:p-12">
                <h2 class="text-2xl @3xl:text-3xl" :class="theme.heading">
                    {{ content.title }}
                </h2>
                <p v-if="content.body" :class="theme.muted">
                    {{ content.body }}
                </p>
            </div>
            <div
                class="flex items-center justify-center p-8 text-white"
                :style="{ background: wash }"
            >
                <SiteLink
                    v-if="site.ctaPage.value"
                    :to="site.ctaPage.value"
                    class="inline-flex items-center gap-2 bg-white px-6 py-3 font-semibold text-slate-900"
                    :class="theme.button"
                    >{{ content.button_label }} <ArrowRight class="size-4"
                /></SiteLink>
            </div>
        </div>

        <!-- Slim and quiet -->
        <div
            v-else
            class="mx-auto flex max-w-6xl flex-col items-start justify-between gap-4 border-y py-8 @3xl:flex-row @3xl:items-center"
            :class="theme.line"
        >
            <p class="text-xl" :class="theme.heading">{{ content.title }}</p>
            <SiteLink
                v-if="site.ctaPage.value"
                :to="site.ctaPage.value"
                class="inline-flex items-center gap-2 text-sm font-semibold underline-offset-4 hover:underline"
                :style="{ color: 'var(--site-primary)' }"
                >{{ content.button_label }} <ArrowRight class="size-4"
            /></SiteLink>
        </div>
    </section>
</template>
