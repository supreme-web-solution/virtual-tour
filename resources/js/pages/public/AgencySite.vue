<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import AgencySite from '@/components/agency-site/AgencySite.vue';
import type { AgencySiteData } from '@/components/agency-site/types';

/**
 * An agency's public website at /{address} or on its custom domain.
 */
defineProps<{
    site: AgencySiteData;
    enquiryUrl: string;
    formToken: string;
}>();
</script>

<template>
    <Head :title="site.content.seo.title || site.content.hero.headline" />
    <AgencySite
        :site="site"
        :enquiry-url="enquiryUrl"
        :form-token="formToken"
        class="min-h-svh"
    />
</template>
