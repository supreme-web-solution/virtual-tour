<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import { PauseCircle } from '@lucide/vue';

defineProps<{ title: string }>();
</script>

<template>
    <Head :title="title">
        <meta name="robots" content="noindex, nofollow" />
    </Head>

    <main
        class="flex min-h-svh flex-col items-center justify-center gap-3 bg-slate-900 p-6 text-center text-slate-200"
    >
        <PauseCircle class="size-10 text-slate-400" />
        <h1 class="text-lg font-semibold">This tour is not available</h1>
        <p class="max-w-sm text-sm text-slate-400">
            “{{ title }}” is paused at the moment. Please check back later.
        </p>
    </main>
</template>
