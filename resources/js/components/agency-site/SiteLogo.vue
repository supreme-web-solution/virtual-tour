<script setup lang="ts">
import { computed } from 'vue';
import SiteLink from '@/components/agency-site/SiteLink.vue';
import { useSite } from '@/components/agency-site/context';

const site = useSite();
const brand = computed(() => site.site.value.brand);
const initials = computed(
    () =>
        brand.value.name
            .split(/\s+/)
            .slice(0, 2)
            .map((word) => word.charAt(0).toUpperCase())
            .join('') || 'A',
);
</script>

<template>
    <SiteLink to="home" class="flex min-w-0 items-center gap-2.5">
        <img
            v-if="brand.logo_url"
            :src="brand.logo_url"
            :alt="brand.name"
            class="h-9 w-auto max-w-[9rem] object-contain"
        />
        <span
            v-else
            class="flex size-9 shrink-0 items-center justify-center text-sm font-bold text-white"
            :class="
                site.theme.value.button === 'rounded-none' ? '' : 'rounded-lg'
            "
            :style="{ background: 'var(--site-primary)' }"
            >{{ initials }}</span
        >
        <span class="truncate font-semibold" :class="site.theme.value.heading">
            {{ brand.name }}
        </span>
    </SiteLink>
</template>
