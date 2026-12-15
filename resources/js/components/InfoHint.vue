<script setup lang="ts">
import { Info } from '@lucide/vue';
import {
    Tooltip,
    TooltipContent,
    TooltipProvider,
    TooltipTrigger,
} from '@/components/ui/tooltip';

/** A small "i" beside a label that explains the field on hover or focus. */
defineProps<{ text: string; label?: string }>();
</script>

<template>
    <TooltipProvider :delay-duration="150">
        <Tooltip>
            <TooltipTrigger as-child>
                <button
                    type="button"
                    class="inline-grid size-4 place-items-center rounded-full text-muted-foreground transition-colors hover:text-foreground focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                    :aria-label="label ?? 'More information'"
                    @click.prevent
                >
                    <Info class="size-3.5" />
                </button>
            </TooltipTrigger>
            <TooltipContent class="max-w-64 text-left font-normal">
                {{ text }}
            </TooltipContent>
        </Tooltip>
    </TooltipProvider>
</template>
