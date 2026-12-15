<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { ChevronRight } from '@lucide/vue';
import discoverRoutes from '@/routes/discover';
import prospectRoutes from '@/routes/prospects';

/** Shows that finding businesses and working them are two halves of one job. */
defineProps<{ current: 'find' | 'prospects' }>();

const steps = [
    {
        key: 'find',
        label: 'Find businesses',
        note: 'Search Google Maps',
        href: discoverRoutes.index.url(),
    },
    {
        key: 'prospects',
        label: 'Work your prospects',
        note: 'Contact, propose and win',
        href: prospectRoutes.index.url(),
    },
] as const;
</script>

<template>
    <nav aria-label="From search to client">
        <ol class="flex flex-wrap items-center gap-2 text-sm">
            <li
                v-for="(step, index) in steps"
                :key="step.key"
                class="flex items-center gap-2"
            >
                <ChevronRight
                    v-if="index"
                    class="size-4 text-muted-foreground"
                    aria-hidden="true"
                />
                <Link
                    :href="step.href"
                    class="flex items-center gap-2 rounded-full border py-1 pr-3 pl-1 transition-colors"
                    :class="
                        current === step.key
                            ? 'border-primary bg-primary/10'
                            : 'bg-card hover:border-foreground/30'
                    "
                    :aria-current="current === step.key ? 'step' : undefined"
                >
                    <span
                        class="flex size-6 items-center justify-center rounded-full text-xs font-semibold"
                        :class="
                            current === step.key
                                ? 'bg-primary text-primary-foreground'
                                : 'bg-muted text-muted-foreground'
                        "
                        >{{ index + 1 }}</span
                    >
                    <span class="font-medium">{{ step.label }}</span>
                    <span class="hidden text-xs text-muted-foreground sm:inline"
                        >· {{ step.note }}</span
                    >
                </Link>
            </li>
        </ol>
    </nav>
</template>
