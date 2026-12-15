<script setup lang="ts">
import { Moon, Sun } from '@lucide/vue';
import { computed, onMounted, ref } from 'vue';
import { useAppearance } from '@/composables/useAppearance';

/**
 * Light / dark switch for the app header.
 */
const { resolvedAppearance, updateAppearance } = useAppearance();

// The server cannot know the visitor's theme, so the first render always
// matches it (light); the real one is shown once the page is in the browser.
const mounted = ref(false);
onMounted(() => (mounted.value = true));
const dark = computed(
    () => mounted.value && resolvedAppearance.value === 'dark',
);
</script>

<template>
    <button
        type="button"
        class="flex size-10 items-center justify-center rounded-full border bg-background text-foreground shadow-xs transition-colors hover:bg-accent focus-visible:ring-[3px] focus-visible:ring-ring/40 focus-visible:outline-none"
        :aria-label="dark ? 'Switch to light mode' : 'Switch to dark mode'"
        :title="dark ? 'Light mode' : 'Dark mode'"
        @click="updateAppearance(dark ? 'light' : 'dark')"
    >
        <Sun v-if="dark" class="size-[18px]" />
        <Moon v-else class="size-[18px]" />
    </button>
</template>
