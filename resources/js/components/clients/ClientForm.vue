<script setup lang="ts">
import type { InertiaForm } from '@inertiajs/vue3';
import InputError from '@/components/InputError.vue';
import NativeSelect from '@/components/NativeSelect.vue';
import { Textarea } from '@/components/ui/textarea';
import type { Option } from '@/types';

export type ClientFields = {
    name: string;
    category: string;
    contact_name: string;
    email: string;
    phone: string;
    website: string;
    address: string;
    city: string;
    country: string;
    notes: string;
};

/**
 * The client details fields, shared by the add dialog and the client page.
 */
const props = defineProps<{
    form: InertiaForm<ClientFields>;
    categories: Option[];
    disabled?: boolean;
}>();

const fields = [
    { key: 'name', label: 'Business name', type: 'text', max: 160, wide: true },
    { key: 'contact_name', label: 'Contact person', type: 'text', max: 120 },
    { key: 'email', label: 'Email', type: 'email', max: 255 },
    { key: 'phone', label: 'Phone', type: 'tel', max: 40 },
    { key: 'website', label: 'Website', type: 'url', max: 255 },
    { key: 'address', label: 'Address', type: 'text', max: 255, wide: true },
    { key: 'city', label: 'City', type: 'text', max: 80 },
    { key: 'country', label: 'Country', type: 'text', max: 80 },
] as const;

const fieldClass =
    'h-9 w-full rounded-md border border-input bg-card px-3 text-sm font-normal shadow-xs outline-none focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50 dark:bg-input/30';

function errorFor(key: string): string | undefined {
    return (props.form.errors as Record<string, string | undefined>)[key];
}
</script>

<template>
    <div class="grid gap-4 sm:grid-cols-2">
        <label
            v-for="field in fields"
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
        <label class="grid gap-1.5 text-sm font-medium sm:col-span-2">
            Category
            <NativeSelect
                v-model="form.category"
                :options="categories"
                placeholder="Choose…"
                :disabled="disabled"
            />
        </label>
        <label class="grid gap-1.5 text-sm font-medium sm:col-span-2">
            Notes
            <Textarea
                v-model="form.notes"
                rows="4"
                maxlength="5000"
                :disabled="disabled"
                class="font-normal"
            />
            <InputError :message="form.errors.notes" />
        </label>
    </div>
</template>
