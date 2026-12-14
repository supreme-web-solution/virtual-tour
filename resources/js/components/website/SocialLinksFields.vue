<script setup lang="ts">
import type { SiteContent } from '@/components/agency-site/types';
import InputError from '@/components/InputError.vue';
import { Label } from '@/components/ui/label';

type Socials = SiteContent['socials'];

const socials = defineModel<Socials>({ required: true });

defineProps<{ errors: Partial<Record<keyof Socials, string>> }>();

const fields: { key: keyof Socials; label: string }[] = [
    { key: 'facebook', label: 'Facebook' },
    { key: 'instagram', label: 'Instagram' },
    { key: 'linkedin', label: 'LinkedIn' },
    { key: 'youtube', label: 'YouTube' },
    { key: 'tiktok', label: 'TikTok' },
    { key: 'x', label: 'X (Twitter)' },
];
</script>

<template>
    <div class="space-y-3">
        <Label>Social links</Label>
        <label
            v-for="field in fields"
            :key="field.key"
            class="grid gap-1.5 text-xs text-muted-foreground"
        >
            {{ field.label }}
            <input
                v-model="socials[field.key]"
                type="url"
                maxlength="255"
                placeholder="https://"
                class="h-9 w-full rounded-md border border-input bg-card px-3 text-sm text-foreground shadow-xs outline-none placeholder:text-muted-foreground focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50 dark:bg-input/30"
            />
            <InputError :message="errors[field.key]" />
        </label>
    </div>
</template>
