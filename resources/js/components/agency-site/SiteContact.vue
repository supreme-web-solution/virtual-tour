<script setup lang="ts">
import { Mail, MapPin, MessageCircle, Phone } from '@lucide/vue';
import { computed } from 'vue';
import type { Component } from 'vue';
import { useSite } from '@/components/agency-site/context';
import SiteEnquiryForm from '@/components/agency-site/SiteEnquiryForm.vue';
import SiteHeading from '@/components/agency-site/SiteHeading.vue';
import SiteSection from '@/components/agency-site/SiteSection.vue';

/**
 * Contact details with a message form: beside it or stacked above it.
 */
defineProps<{ alt?: boolean }>();

const site = useSite();
const content = computed(() => site.site.value.content.contact);
const contact = computed(() => site.site.value.contact);
const layout = computed(() => site.variant('contact'));
const theme = computed(() => site.theme.value);
const whatsapp = computed(() => {
    const digits = contact.value.whatsapp?.replace(/\D/g, '');

    return digits ? `https://wa.me/${digits}` : null;
});
type Detail = {
    icon: Component;
    label: string;
    value: string;
    href: string | null;
};

const details = computed<Detail[]>(() => {
    const list: Detail[] = [];
    const { email, phone, location } = contact.value;

    if (email) {
        list.push({
            icon: Mail,
            label: 'Email',
            value: email,
            href: `mailto:${email}`,
        });
    }

    if (phone) {
        list.push({
            icon: Phone,
            label: 'Phone',
            value: phone,
            href: `tel:${phone}`,
        });
    }

    if (whatsapp.value) {
        list.push({
            icon: MessageCircle,
            label: 'WhatsApp',
            value: 'Message us',
            href: whatsapp.value,
        });
    }

    if (location) {
        list.push({
            icon: MapPin,
            label: 'Based in',
            value: location,
            href: null,
        });
    }

    return list;
});
</script>

<template>
    <SiteSection name="contact" :alt="alt">
        <div
            v-if="layout === 'split'"
            class="grid items-start gap-10 @3xl:grid-cols-[1fr_1.3fr]"
        >
            <div class="space-y-6">
                <SiteHeading
                    :title="content.title"
                    :intro="content.intro"
                    eyebrow="Contact"
                />
                <ul class="space-y-4">
                    <li
                        v-for="item in details"
                        :key="item.label"
                        class="flex items-start gap-3"
                    >
                        <span
                            class="flex size-10 shrink-0 items-center justify-center text-white"
                            :class="
                                theme.button === 'rounded-none'
                                    ? ''
                                    : 'rounded-xl'
                            "
                            :style="{ background: 'var(--site-primary)' }"
                            ><component :is="item.icon" class="size-4.5"
                        /></span>
                        <span class="text-sm">
                            <span class="block text-xs" :class="theme.muted">{{
                                item.label
                            }}</span>
                            <a
                                v-if="item.href"
                                :href="item.href"
                                class="font-medium underline-offset-4 hover:underline"
                                >{{ item.value }}</a
                            >
                            <span v-else class="font-medium">{{
                                item.value
                            }}</span>
                        </span>
                    </li>
                </ul>
                <p
                    v-if="contact.service_areas"
                    class="text-sm"
                    :class="theme.muted"
                >
                    We cover: {{ contact.service_areas }}
                </p>
            </div>
            <SiteEnquiryForm kind="contact" />
        </div>

        <div v-else class="mx-auto max-w-3xl space-y-8">
            <SiteHeading
                :title="content.title"
                :intro="content.intro"
                eyebrow="Contact"
                center
            />
            <div class="grid gap-4 @2xl:grid-cols-2">
                <a
                    v-for="item in details"
                    :key="item.label"
                    :href="item.href ?? undefined"
                    class="flex items-center gap-3 p-4"
                    :class="theme.card"
                >
                    <span
                        class="flex size-10 shrink-0 items-center justify-center text-white"
                        :class="
                            theme.button === 'rounded-none' ? '' : 'rounded-xl'
                        "
                        :style="{ background: 'var(--site-primary)' }"
                        ><component :is="item.icon" class="size-4.5"
                    /></span>
                    <span class="min-w-0 text-sm"
                        ><span class="block text-xs" :class="theme.muted">{{
                            item.label
                        }}</span
                        ><span class="block truncate font-medium">{{
                            item.value
                        }}</span></span
                    >
                </a>
            </div>
            <SiteEnquiryForm kind="contact" />
        </div>
    </SiteSection>
</template>
