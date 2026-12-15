<script setup lang="ts">
import { Link, usePage } from '@inertiajs/vue3';
import {
    Bot,
    Coins,
    History,
    LayoutDashboard,
    Megaphone,
    ScrollText,
} from '@lucide/vue';
import { computed } from 'vue';
import { useAiCallingUrl } from '@/lib/aiCalling';
import billing from '@/routes/billing';

const page = usePage();
const url = useAiCallingUrl();
const tabs = computed(() => [
    { title: 'Overview', href: url(), icon: LayoutDashboard },
    { title: 'Voice Agents', href: url('/agents'), icon: Bot },
    { title: 'Campaigns', href: url('/campaigns'), icon: Megaphone },
    { title: 'Call History', href: url('/history'), icon: History },
    { title: 'Credits & usage', href: billing.index.url(), icon: Coins },
    { title: 'Activity', href: url('/activity'), icon: ScrollText },
]);
const path = computed(() => page.url.split('?')[0]);
</script>

<template>
    <nav
        class="mb-4 flex flex-wrap gap-1 rounded-xl border border-border bg-card p-1 shadow-sm"
    >
        <Link
            v-for="t in tabs"
            :key="t.href"
            :href="t.href"
            class="flex shrink-0 items-center gap-2 rounded-lg px-3.5 py-2 text-sm font-medium transition-colors"
            :class="
                path === t.href
                    ? 'bg-primary/10 text-primary shadow-sm ring-1 ring-primary/15'
                    : 'text-foreground/70 hover:bg-muted hover:text-foreground'
            "
        >
            <component :is="t.icon" class="size-4" />
            {{ t.title }}
        </Link>
    </nav>
</template>
