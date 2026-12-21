<script setup lang="ts">
import { Check } from '@lucide/vue';

/**
 * A short list of layouts to choose from, one per row, with the chosen one marked.
 */
defineProps<{
    options: { value: string; label: string }[];
    modelValue: string;
    columns?: boolean;
}>();

defineEmits<{ 'update:modelValue': [value: string] }>();
</script>

<template>
    <div
        class="grid gap-1.5"
        :class="columns ? 'grid-cols-2' : ''"
        role="radiogroup"
    >
        <button
            v-for="option in options"
            :key="option.value"
            type="button"
            role="radio"
            :aria-checked="modelValue === option.value"
            class="flex items-center justify-between gap-2 rounded-md border px-2.5 py-2 text-left text-xs transition"
            :class="
                modelValue === option.value
                    ? 'border-sky-500 bg-sky-50 font-medium dark:bg-sky-950/30'
                    : 'hover:bg-muted/50'
            "
            @click="$emit('update:modelValue', option.value)"
        >
            <span>{{ option.label }}</span>
            <Check
                v-if="modelValue === option.value"
                class="size-3.5 shrink-0 text-sky-600"
            />
        </button>
    </div>
</template>
