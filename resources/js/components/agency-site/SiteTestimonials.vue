<script setup lang="ts">
import { Quote } from '@lucide/vue';
import { computed, ref } from 'vue';
import { useSite } from '@/components/agency-site/context';
import SiteHeading from '@/components/agency-site/SiteHeading.vue';
import SiteSection from '@/components/agency-site/SiteSection.vue';

/**
 * What clients say, as cards or one large quote at a time.
 */
defineProps<{ alt?: boolean }>();

const site = useSite();
const items = computed(() => site.site.value.content.testimonials.items);
const layout = computed(() => site.variant('testimonials'));
const theme = computed(() => site.theme.value);
const current = ref(0);
const shown = computed(
    () => items.value[Math.min(current.value, items.value.length - 1)],
);
</script>

<template>
    <SiteSection name="testimonials" :alt="alt">
        <SiteHeading
            title="What clients say"
            eyebrow="Kind words"
            :center="layout === 'spotlight'"
        />

        <div
            v-if="layout === 'cards'"
            class="mt-10 grid gap-5 @2xl:grid-cols-2 @5xl:grid-cols-3"
        >
            <figure
                v-for="(item, index) in items"
                :key="index"
                class="flex flex-col gap-4 p-6"
                :class="theme.card"
            >
                <Quote
                    class="size-7"
                    :style="{ color: 'var(--site-accent)' }"
                />
                <blockquote class="flex-1 leading-relaxed">
                    {{ item.quote }}
                </blockquote>
                <figcaption class="text-sm">
                    <span class="font-semibold">{{ item.author }}</span>
                    <span v-if="item.role" :class="theme.muted">
                        · {{ item.role }}</span
                    >
                </figcaption>
            </figure>
        </div>

        <figure
            v-else-if="shown"
            class="mx-auto mt-10 max-w-3xl space-y-6 text-center"
        >
            <Quote
                class="mx-auto size-10"
                :style="{ color: 'var(--site-accent)' }"
            />
            <blockquote
                class="text-2xl leading-relaxed @3xl:text-3xl"
                :class="theme.heading"
            >
                “{{ shown.quote }}”
            </blockquote>
            <figcaption class="text-sm">
                <span class="font-semibold">{{ shown.author }}</span>
                <span v-if="shown.role" :class="theme.muted">
                    · {{ shown.role }}</span
                >
            </figcaption>
            <div v-if="items.length > 1" class="flex justify-center gap-2">
                <button
                    v-for="(_, index) in items"
                    :key="index"
                    type="button"
                    class="size-2.5 rounded-full transition"
                    :class="index === current ? '' : 'opacity-30'"
                    :style="{ background: 'var(--site-primary)' }"
                    :aria-label="`Show quote ${index + 1}`"
                    @click="current = index"
                />
            </div>
        </figure>
    </SiteSection>
</template>
