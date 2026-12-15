<script setup lang="ts">
import { ref, watch } from 'vue';

/**
 * One brand colour: a round swatch that opens the colour picker, and the hex
 * code to type or paste. Only a complete, valid code is accepted.
 */
defineProps<{ label: string }>();

const colour = defineModel<string>({ required: true });
const typed = ref(colour.value.toUpperCase());

watch(colour, (value) => (typed.value = value.toUpperCase()));

function type(value: string): void {
    typed.value = value;
    const hex = value.startsWith('#') ? value : `#${value}`;

    if (/^#[0-9a-f]{6}$/i.test(hex)) {
        colour.value = hex.toLowerCase();
    }
}
</script>

<template>
    <div class="grid gap-1.5">
        <span class="text-sm font-medium">{{ label }}</span>
        <div
            class="flex items-center gap-3 rounded-xl border bg-background p-2 transition focus-within:border-ring focus-within:ring-[3px] focus-within:ring-ring/30"
        >
            <label
                class="relative size-9 shrink-0 cursor-pointer overflow-hidden rounded-full shadow-inner ring-1 ring-black/10 transition hover:scale-105"
                :style="{ background: colour }"
                :title="`Pick: ${label}`"
            >
                <input
                    :value="colour"
                    type="color"
                    class="absolute inset-0 size-full cursor-pointer opacity-0"
                    :aria-label="label"
                    @input="colour = ($event.target as HTMLInputElement).value"
                />
            </label>
            <input
                :value="typed"
                type="text"
                maxlength="7"
                spellcheck="false"
                class="w-full min-w-0 bg-transparent font-mono text-sm uppercase outline-none"
                :aria-label="`${label} code`"
                @input="type(($event.target as HTMLInputElement).value)"
            />
        </div>
    </div>
</template>
