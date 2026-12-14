<script setup lang="ts">
import type { InertiaForm } from '@inertiajs/vue3';
import InputError from '@/components/InputError.vue';
import NativeSelect from '@/components/NativeSelect.vue';
import { Textarea } from '@/components/ui/textarea';
import type { Option } from '@/types';

export type ProspectFieldValues = {
    name: string;
    category: string;
    contact_name: string;
    email: string;
    phone: string;
    website: string;
    address: string;
    city: string;
    country: string;
    maps_url: string;
    rating: string | number;
    reviews_count: string | number;
    tour_status: string;
    stage: string;
    deal_value: string | number;
    notes: string;
    assigned_to: string;
};

/**
 * The prospect detail fields, shared by the add sheet and the prospect page.
 */
const props = defineProps<{
    form: InertiaForm<ProspectFieldValues>;
    options: {
        stages: Option[];
        categories: Option[];
        tourStatuses: Option[];
        members: Option[];
    };
    currency: string;
    disabled?: boolean;
    withStage?: boolean;
}>();

const textFields = [
    { key: 'name', label: 'Business name', type: 'text', max: 160, wide: true },
    { key: 'contact_name', label: 'Contact person', type: 'text', max: 120 },
    { key: 'email', label: 'Email', type: 'email', max: 255 },
    { key: 'phone', label: 'Phone', type: 'tel', max: 40 },
    { key: 'website', label: 'Website', type: 'url', max: 255 },
    { key: 'address', label: 'Address', type: 'text', max: 255, wide: true },
    { key: 'city', label: 'City', type: 'text', max: 80 },
    { key: 'country', label: 'Country', type: 'text', max: 80 },
    {
        key: 'maps_url',
        label: 'Google Maps link',
        type: 'url',
        max: 2000,
        wide: true,
    },
] as const;

const fieldClass =
    'h-9 w-full rounded-md border border-input bg-card px-3 text-sm font-normal shadow-xs outline-none focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50 disabled:opacity-60 dark:bg-input/30';

function errorFor(key: string): string | undefined {
    return (props.form.errors as Record<string, string | undefined>)[key];
}
</script>

<template>
    <div class="grid gap-4 sm:grid-cols-2">
        <label
            v-for="field in textFields"
            :key="field.key"
            class="grid gap-1.5 text-sm font-medium"
            :class="'wide' in field ? 'sm:col-span-2' : ''"
        >
            {{ field.label }}
            <input
                v-model="form[field.key]"
                :type="field.type"
                :maxlength="field.max"
                :required="field.key === 'name'"
                :disabled="disabled"
                :class="fieldClass"
            />
            <InputError :message="errorFor(field.key)" />
        </label>

        <label class="grid gap-1.5 text-sm font-medium">
            Category
            <NativeSelect
                v-model="form.category"
                :options="options.categories"
                placeholder="Choose…"
                :disabled="disabled"
            />
        </label>
        <label class="grid gap-1.5 text-sm font-medium">
            Virtual tour today
            <NativeSelect
                v-model="form.tour_status"
                :options="options.tourStatuses"
                :disabled="disabled"
            />
        </label>
        <label class="grid gap-1.5 text-sm font-medium">
            Rating
            <input
                v-model="form.rating"
                type="number"
                min="0"
                max="5"
                step="0.1"
                :disabled="disabled"
                :class="fieldClass"
            />
            <InputError :message="form.errors.rating" />
        </label>
        <label class="grid gap-1.5 text-sm font-medium">
            Reviews
            <input
                v-model="form.reviews_count"
                type="number"
                min="0"
                :disabled="disabled"
                :class="fieldClass"
            />
        </label>
        <label v-if="withStage" class="grid gap-1.5 text-sm font-medium">
            Stage
            <NativeSelect
                v-model="form.stage"
                :options="options.stages"
                :disabled="disabled"
            />
        </label>
        <label
            class="grid gap-1.5 text-sm font-medium"
            :class="withStage ? '' : 'sm:col-span-2'"
        >
            Deal value ({{ currency }})
            <input
                v-model="form.deal_value"
                type="number"
                min="0"
                step="0.01"
                :disabled="disabled"
                :class="fieldClass"
            />
            <InputError :message="form.errors.deal_value" />
        </label>
        <label class="grid gap-1.5 text-sm font-medium sm:col-span-2">
            Assigned to
            <NativeSelect
                v-model="form.assigned_to"
                :options="options.members"
                placeholder="Nobody"
                :disabled="disabled"
            />
            <InputError :message="form.errors.assigned_to" />
        </label>
        <label class="grid gap-1.5 text-sm font-medium sm:col-span-2">
            Notes
            <Textarea
                v-model="form.notes"
                rows="5"
                maxlength="5000"
                :disabled="disabled"
                class="font-normal"
            />
            <InputError :message="form.errors.notes" />
        </label>
    </div>
</template>
