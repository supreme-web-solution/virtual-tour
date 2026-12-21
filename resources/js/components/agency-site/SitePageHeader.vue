<script setup lang="ts">
import { useSite } from '@/components/agency-site/context';

/**
 * The slim heading at the top of every page except the home page.
 */
defineProps<{ title: string; intro?: string | null }>();

const site = useSite();
</script>

<template>
    <header class="px-5 pt-14 pb-4 @3xl:pt-20">
        <div class="mx-auto max-w-6xl space-y-3">
            <span
                class="block h-1 w-12 rounded-full"
                :style="{ background: 'var(--site-accent)' }"
            />
            <h1
                class="text-4xl @3xl:text-5xl"
                :class="site.theme.value.heading"
            >
                {{ title }}
            </h1>
            <p
                v-if="intro"
                class="max-w-2xl text-lg"
                :class="site.theme.value.muted"
            >
                {{ intro }}
            </p>
        </div>
    </header>
</template>
