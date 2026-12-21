<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { computed } from 'vue';
import { useSite } from '@/components/agency-site/context';
import type { SitePageKey } from '@/components/agency-site/types';

/**
 * A link to one of the site's pages. On the live site it is a real link; in the
 * editor it changes the page shown in the preview. Either way it knows when it
 * points at the page being shown.
 */
const props = defineProps<{ to: SitePageKey }>();

const site = useSite();
const active = computed(() => site.page.value === props.to);
</script>

<template>
    <a
        v-if="site.editing.value"
        :href="site.hrefFor(to)"
        :data-active="active"
        :aria-current="active ? 'page' : undefined"
        @click.prevent="site.goTo(to, $event)"
    >
        <slot />
    </a>
    <Link
        v-else
        :href="site.hrefFor(to)"
        :data-active="active"
        :aria-current="active ? 'page' : undefined"
    >
        <slot />
    </Link>
</template>
