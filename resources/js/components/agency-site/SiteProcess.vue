<script setup lang="ts">
import { computed } from 'vue';
import { useSite } from '@/components/agency-site/context';
import SiteHeading from '@/components/agency-site/SiteHeading.vue';
import SiteSection from '@/components/agency-site/SiteSection.vue';

/**
 * How a project goes, step by step: in a row, down a timeline or as cards.
 */
defineProps<{ alt?: boolean }>();

const site = useSite();
const content = computed(() => site.site.value.content.process);
const layout = computed(() => site.variant('process'));
const theme = computed(() => site.theme.value);
</script>

<template>
    <SiteSection name="process" :alt="alt">
        <SiteHeading
            :title="content.title"
            :intro="content.intro"
            eyebrow="How it works"
        />

        <!-- Numbered steps in a row -->
        <ol v-if="layout === 'steps'" class="mt-12 grid gap-8 @3xl:grid-cols-4">
            <li
                v-for="(step, index) in content.items"
                :key="index"
                class="relative space-y-3"
            >
                <span
                    class="flex size-12 items-center justify-center text-lg font-bold text-white"
                    :class="
                        theme.button === 'rounded-none' ? '' : 'rounded-full'
                    "
                    :style="{ background: 'var(--site-primary)' }"
                    >{{ index + 1 }}</span
                >
                <span
                    v-if="index < content.items.length - 1"
                    class="absolute top-6 left-14 hidden h-px w-[calc(100%-3.5rem)] border-t border-dashed @3xl:block"
                    :class="theme.line"
                />
                <h3 class="font-semibold">{{ step.title }}</h3>
                <p class="text-sm leading-relaxed" :class="theme.muted">
                    {{ step.description }}
                </p>
            </li>
        </ol>

        <!-- Vertical timeline -->
        <ol
            v-else-if="layout === 'timeline'"
            class="mt-12 max-w-2xl space-y-8 border-l-2 pl-8"
            :class="theme.line"
        >
            <li
                v-for="(step, index) in content.items"
                :key="index"
                class="relative"
            >
                <span
                    class="absolute top-0 -left-[3.1rem] flex size-9 items-center justify-center rounded-full text-sm font-bold text-white ring-4 ring-[var(--site-secondary)]/10"
                    :style="{ background: 'var(--site-primary)' }"
                    >{{ index + 1 }}</span
                >
                <h3 class="text-lg font-semibold">{{ step.title }}</h3>
                <p class="mt-1 leading-relaxed" :class="theme.muted">
                    {{ step.description }}
                </p>
            </li>
        </ol>

        <!-- Step cards -->
        <ol v-else class="mt-10 grid gap-5 @2xl:grid-cols-2 @5xl:grid-cols-4">
            <li
                v-for="(step, index) in content.items"
                :key="index"
                class="space-y-2 p-6"
                :class="theme.card"
            >
                <span
                    class="text-5xl font-bold tabular-nums opacity-25"
                    :style="{ color: 'var(--site-primary)' }"
                    >{{ String(index + 1).padStart(2, '0') }}</span
                >
                <h3 class="font-semibold">{{ step.title }}</h3>
                <p class="text-sm leading-relaxed" :class="theme.muted">
                    {{ step.description }}
                </p>
            </li>
        </ol>
    </SiteSection>
</template>
