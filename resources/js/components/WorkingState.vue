<script setup lang="ts">
import type { LucideIcon } from '@lucide/vue';
import { useIntervalFn } from '@vueuse/core';
import { computed, ref } from 'vue';
import ProgressBorder from '@/components/ProgressBorder.vue';

const props = defineProps<{
    icon: LucideIcon;
    title: string;
    /** What is going on, shown one after another. */
    steps: string[];
    /** Reassurance under the steps, such as that it is safe to leave. */
    hint?: string;
    /** When the work began, so a reload does not restart the clock. */
    since?: string | null;
    /** A slim one-line version that does not push the page around. */
    compact?: boolean;
}>();

const opened = Date.now();
const now = ref(opened);
useIntervalFn(() => (now.value = Date.now()), 1000);

const seconds = computed(() =>
    Math.max(
        0,
        Math.floor(
            (now.value -
                (props.since ? new Date(props.since).getTime() : opened)) /
                1000,
        ),
    ),
);
const clock = computed(
    () =>
        `${Math.floor(seconds.value / 60)}:${String(seconds.value % 60).padStart(2, '0')}`,
);
// The last step stays: a list that starts over looks stuck.
const step = computed(
    () =>
        props.steps[
            Math.min(
                props.steps.length - 1,
                Math.floor((now.value - opened) / 5000),
            )
        ],
);
</script>

<template>
    <ProgressBorder v-if="compact" active class="rounded-xl">
        <div
            class="flex items-center gap-3 rounded-xl border bg-card px-4 py-3"
            role="status"
        >
            <span
                class="grid size-9 shrink-0 place-items-center rounded-lg bg-primary/10 text-primary"
            >
                <component
                    :is="icon"
                    class="size-4.5 motion-safe:animate-pulse"
                />
            </span>
            <div class="min-w-0 flex-1">
                <p class="truncate text-sm font-medium">{{ title }}</p>
                <p class="truncate text-xs text-muted-foreground">
                    {{ step }}
                    <span v-if="hint" class="hidden sm:inline">
                        · {{ hint }}</span
                    >
                </p>
            </div>
            <span
                class="shrink-0 text-xs text-muted-foreground tabular-nums"
                aria-hidden="true"
                >{{ clock }}</span
            >
        </div>
    </ProgressBorder>
    <div
        v-else
        class="relative flex flex-col items-center gap-4 overflow-hidden rounded-2xl border bg-card px-6 py-12 text-center shadow-sm"
        role="status"
    >
        <div class="relative flex size-24 items-center justify-center">
            <span
                v-for="ring in 3"
                :key="ring"
                class="absolute inset-0 rounded-full border-2 border-primary/40 opacity-0 motion-safe:animate-ping"
                :style="{
                    animationDuration: '2.4s',
                    animationDelay: `${(ring - 1) * 0.8}s`,
                }"
                aria-hidden="true"
            />
            <span
                class="absolute inset-3 rounded-full bg-primary/10"
                aria-hidden="true"
            />
            <component
                :is="icon"
                class="relative size-8 text-primary motion-safe:animate-pulse"
            />
        </div>

        <div class="space-y-1">
            <h3 class="font-semibold tracking-tight">{{ title }}</h3>
            <p class="text-sm text-muted-foreground">{{ step }}</p>
        </div>

        <div
            class="h-1 w-48 overflow-hidden rounded-full bg-muted"
            aria-hidden="true"
        >
            <div class="working-bar h-full w-1/3 rounded-full bg-primary" />
        </div>

        <p class="text-xs text-muted-foreground" aria-hidden="true">
            {{ clock }}
        </p>
        <p v-if="hint" class="max-w-sm text-xs text-muted-foreground">
            {{ hint }}
        </p>
        <slot />
    </div>
</template>

<style scoped>
.working-bar {
    animation: working 1.6s ease-in-out infinite;
}

@keyframes working {
    from {
        transform: translateX(-100%);
    }
    to {
        transform: translateX(300%);
    }
}

@media (prefers-reduced-motion: reduce) {
    .working-bar {
        animation: none;
        width: 100%;
        opacity: 0.5;
    }
}
</style>
