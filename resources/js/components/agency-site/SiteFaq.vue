<script setup lang="ts">
import { ChevronDown } from '@lucide/vue';
import { computed } from 'vue';
import { useSite } from '@/components/agency-site/context';
import SiteHeading from '@/components/agency-site/SiteHeading.vue';
import SiteSection from '@/components/agency-site/SiteSection.vue';

/**
 * Common questions, as an open-and-close list or two columns shown in full.
 */
defineProps<{ alt?: boolean }>();

const site = useSite();
const content = computed(() => site.site.value.content.faq);
const layout = computed(() => site.variant('faq'));
const theme = computed(() => site.theme.value);
</script>

<template>
    <SiteSection name="faq" :alt="alt">
        <SiteHeading
            :title="content.title"
            :intro="content.intro"
            eyebrow="FAQ"
        />

        <div
            v-if="layout === 'accordion'"
            class="mt-10 max-w-3xl divide-y border-y"
            :class="theme.line"
        >
            <details
                v-for="(item, index) in content.items"
                :key="index"
                class="group py-5"
                :open="index === 0"
            >
                <summary
                    class="flex cursor-pointer list-none items-center justify-between gap-4 font-semibold"
                >
                    {{ item.title }}
                    <ChevronDown
                        class="size-5 shrink-0 transition group-open:rotate-180"
                    />
                </summary>
                <p class="mt-3 leading-relaxed" :class="theme.muted">
                    {{ item.description }}
                </p>
            </details>
        </div>

        <div v-else class="mt-10 grid gap-x-12 gap-y-8 @3xl:grid-cols-2">
            <div
                v-for="(item, index) in content.items"
                :key="index"
                class="space-y-2"
            >
                <h3 class="font-semibold">{{ item.title }}</h3>
                <p class="leading-relaxed" :class="theme.muted">
                    {{ item.description }}
                </p>
            </div>
        </div>
    </SiteSection>
</template>
