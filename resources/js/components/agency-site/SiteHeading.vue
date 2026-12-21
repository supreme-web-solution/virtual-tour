<script setup lang="ts">
import { useSite } from '@/components/agency-site/context';

/**
 * A section's title and introduction.
 */
defineProps<{
    title: string;
    intro?: string | null;
    eyebrow?: string;
    center?: boolean;
}>();

const site = useSite();
</script>

<template>
    <div
        class="max-w-2xl space-y-3"
        :class="center ? 'mx-auto text-center' : ''"
    >
        <p
            v-if="eyebrow"
            :class="site.theme.value.eyebrow"
            :style="{ color: 'var(--site-accent)' }"
        >
            {{ eyebrow }}
        </p>
        <h2 class="text-3xl @3xl:text-4xl" :class="site.theme.value.heading">
            {{ title }}
        </h2>
        <p v-if="intro" :class="site.theme.value.muted">{{ intro }}</p>
    </div>
</template>
