<script setup lang="ts">
import { useSite } from '@/components/agency-site/context';
import type { SitePart } from '@/components/agency-site/types';

/**
 * The frame every section sits in: its anchor, spacing, alternating
 * background, and the highlight that lets the editor select it.
 */
defineProps<{ name: SitePart; alt?: boolean; headless?: boolean }>();

const site = useSite();
</script>

<template>
    <section
        :id="`site-${name}`"
        class="scroll-mt-16 px-5 py-16 @3xl:py-24"
        :class="[
            alt ? site.theme.value.alt : '',
            headless ? 'pt-6 @3xl:pt-8' : '',
        ]"
        v-bind="site.part(name)"
    >
        <div class="mx-auto max-w-6xl">
            <slot />
        </div>
    </section>
</template>
