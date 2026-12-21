<script setup lang="ts">
import { CalendarCheck } from '@lucide/vue';
import { computed } from 'vue';
import { useSite } from '@/components/agency-site/context';
import SiteEnquiryForm from '@/components/agency-site/SiteEnquiryForm.vue';
import SiteHeading from '@/components/agency-site/SiteHeading.vue';
import SiteSection from '@/components/agency-site/SiteSection.vue';

/**
 * Book a shoot: words beside the form, or a centered card.
 */
defineProps<{ alt?: boolean }>();

const site = useSite();
const content = computed(() => site.site.value.content.booking);
const layout = computed(() => site.variant('booking'));
const theme = computed(() => site.theme.value);
</script>

<template>
    <SiteSection name="booking" :alt="alt">
        <div
            v-if="layout === 'split'"
            class="grid items-start gap-10 @3xl:grid-cols-[1fr_1.3fr]"
        >
            <div class="space-y-5">
                <SiteHeading
                    :title="content.title"
                    :intro="content.intro"
                    eyebrow="Book a shoot"
                />
                <ul class="space-y-3 text-sm" :class="theme.muted">
                    <li class="flex items-center gap-2.5">
                        <CalendarCheck
                            class="size-4"
                            :style="{ color: 'var(--site-accent)' }"
                        />
                        We reply within one working day
                    </li>
                    <li class="flex items-center gap-2.5">
                        <CalendarCheck
                            class="size-4"
                            :style="{ color: 'var(--site-accent)' }"
                        />
                        No payment to send a request
                    </li>
                </ul>
            </div>
            <SiteEnquiryForm kind="booking" />
        </div>

        <div v-else class="mx-auto max-w-2xl space-y-8">
            <SiteHeading
                :title="content.title"
                :intro="content.intro"
                eyebrow="Book a shoot"
                center
            />
            <SiteEnquiryForm kind="booking" />
        </div>
    </SiteSection>
</template>
