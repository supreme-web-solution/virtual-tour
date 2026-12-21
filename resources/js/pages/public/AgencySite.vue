<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import { computed } from 'vue';
import AgencySite from '@/components/agency-site/AgencySite.vue';
import type {
    AgencySiteData,
    SitePageKey,
} from '@/components/agency-site/types';

/**
 * One page of an agency's public website, at /{address} or on its custom domain.
 */
const props = defineProps<{
    site: AgencySiteData;
    page: SitePageKey;
    enquiryUrl: string;
    formToken: string;
}>();

const title = computed(() =>
    props.page === 'home'
        ? props.site.content.seo.title || props.site.content.hero.headline
        : `${props.site.pages.find((page) => page.key === props.page)?.label ?? ''} · ${props.site.brand.name}`,
);
</script>

<template>
    <Head :title="title" />
    <AgencySite
        :site="site"
        :page="page"
        :enquiry-url="enquiryUrl"
        :form-token="formToken"
        class="min-h-svh"
    />
</template>
