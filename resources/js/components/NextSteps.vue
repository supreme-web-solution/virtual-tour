<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { ArrowRight, Check } from '@lucide/vue';
import { computed } from 'vue';
import { Button } from '@/components/ui/button';

export type NextStep = {
    key: string;
    title: string;
    hint: string;
    url: string;
    done: boolean;
};

const props = defineProps<{ steps: NextStep[] }>();

const done = computed(() => props.steps.filter((step) => step.done).length);
const next = computed(() => props.steps.find((step) => !step.done));
</script>

<template>
    <section class="rounded-2xl border bg-card p-4 shadow-sm">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <div>
                <p class="text-xs text-muted-foreground">
                    Your next step · {{ done }} of {{ steps.length }} done
                </p>
                <h2 class="font-semibold">{{ next?.title }}</h2>
                <p class="text-sm text-muted-foreground">{{ next?.hint }}</p>
            </div>
            <Button v-if="next" as-child>
                <Link :href="next.url">Do it now <ArrowRight /></Link>
            </Button>
        </div>
        <ol class="mt-3 flex flex-wrap gap-2">
            <li v-for="step in steps" :key="step.key">
                <Link
                    :href="step.url"
                    class="flex items-center gap-1.5 rounded-full border px-3 py-1 text-xs transition-colors hover:border-primary"
                    :class="
                        step.done
                            ? 'text-muted-foreground line-through'
                            : step.key === next?.key
                              ? 'border-primary font-medium'
                              : ''
                    "
                >
                    <Check v-if="step.done" class="size-3" />
                    {{ step.title }}
                </Link>
            </li>
        </ol>
    </section>
</template>
