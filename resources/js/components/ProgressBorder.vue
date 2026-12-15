<script setup lang="ts">
/**
 * Wraps a card or button while something is being made. A light of sky, violet
 * and pink runs around its border. Give it a progress (0 to 100) and a bar
 * along the top edge fills as the work moves on, so it doubles as a tracker.
 * Pass the corner rounding as a class (for example "rounded-xl").
 */
withDefaults(
    defineProps<{
        active?: boolean;
        /** 0 to 100. Leave out when the progress cannot be known. */
        progress?: number | null;
    }>(),
    { active: false, progress: null },
);
</script>

<template>
    <div class="relative" :class="{ 'progress-border': active }">
        <slot />
        <div
            v-if="active && progress !== null"
            class="pointer-events-none absolute inset-x-3 top-0 z-10 h-[3px] overflow-hidden rounded-full bg-black/5 dark:bg-white/10"
            role="progressbar"
            :aria-valuenow="Math.round(progress)"
            aria-valuemin="0"
            aria-valuemax="100"
        >
            <div
                class="h-full rounded-full bg-gradient-to-r from-sky-400 via-violet-500 to-pink-500 transition-[width] duration-700"
                :style="{ width: `${Math.max(4, Math.min(100, progress))}%` }"
            />
        </div>
    </div>
</template>

<style>
@property --pb-angle {
    syntax: '<angle>';
    initial-value: 0deg;
    inherits: false;
}

.progress-border::after {
    content: '';
    position: absolute;
    inset: 0;
    z-index: 10;
    border-radius: inherit;
    padding: 2px;
    background: conic-gradient(
        from var(--pb-angle),
        transparent 0 50%,
        #38bdf8 68%,
        #8b5cf6 84%,
        #ec4899 100%
    );
    -webkit-mask:
        linear-gradient(#000 0 0) content-box,
        linear-gradient(#000 0 0);
    -webkit-mask-composite: xor;
    mask-composite: exclude;
    animation: pb-spin 2.6s linear infinite;
    pointer-events: none;
}

@keyframes pb-spin {
    to {
        --pb-angle: 360deg;
    }
}

@media (prefers-reduced-motion: reduce) {
    .progress-border::after {
        animation: none;
        background: linear-gradient(90deg, #38bdf8, #8b5cf6, #ec4899);
    }
}
</style>
