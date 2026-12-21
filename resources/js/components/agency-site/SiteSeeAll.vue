<script setup lang="ts">
import { ArrowRight } from '@lucide/vue';
import SiteLink from '@/components/agency-site/SiteLink.vue';
import type { SitePageKey } from '@/components/agency-site/types';

/** The link under a home page teaser that opens the full page. */
defineProps<{ to: SitePageKey; label: string }>();
</script>

<template>
    <div class="mt-10">
        <SiteLink
            :to="to"
            class="inline-flex items-center gap-2 text-sm font-semibold transition hover:gap-3"
            :style="{ color: 'var(--site-primary)' }"
            >{{ label }} <ArrowRight class="size-4"
        /></SiteLink>
    </div>
</template>
