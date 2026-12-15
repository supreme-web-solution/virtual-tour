<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import {
    CircleCheck,
    Coins,
    CreditCard,
    Mail,
    Plug,
    Send,
    SlidersHorizontal,
} from '@lucide/vue';
import { computed, nextTick, ref } from 'vue';
import SettingsCard from '@/components/admin/SettingsCard.vue';
import PageHeader from '@/components/PageHeader.vue';
import { Button } from '@/components/ui/button';
import admin from '@/routes/admin';
import type { SettingsGroup } from '@/types';

const props = defineProps<{
    groups: SettingsGroup[];
    hasPlans: boolean;
    adminEmail: string;
}>();

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Admin', href: admin.dashboard() },
            { title: 'Settings', href: admin.settings.index() },
        ],
    },
});

type Tab = 'services' | 'email' | 'payments' | 'limits';
const tabs = [
    { value: 'services' as const, label: 'AI & services', icon: Plug },
    { value: 'email' as const, label: 'Email', icon: Mail },
    { value: 'payments' as const, label: 'Plan payments', icon: CreditCard },
    { value: 'limits' as const, label: 'Prices & limits', icon: Coins },
];
const tab = ref<Tab>('services');

const shown = computed(() =>
    props.groups.filter((group) => group.tab === tab.value),
);
const missing = computed(() =>
    props.groups.filter((group) => group.required && !group.connected),
);
const stepsLeft = computed(
    () => missing.value.length + (props.hasPlans ? 0 : 1),
);

async function open(group: SettingsGroup): Promise<void> {
    tab.value = group.tab;
    await nextTick();
    document
        .getElementById(`settings-${group.id}`)
        ?.scrollIntoView({ behavior: 'smooth', block: 'start' });
}

function sendTestEmail(): void {
    router.post(
        admin.settings.testEmail.url(),
        {},
        { preserveScroll: true, preserveState: true },
    );
}
</script>

<template>
    <Head title="Settings · Admin" />

    <div class="flex flex-1 flex-col gap-5 p-4 md:p-6">
        <PageHeader
            title="Platform settings"
            :icon="SlidersHorizontal"
            tone="sky"
            description="Set up the services the platform uses. Changes work straight away; no server access needed."
        />

        <section
            v-if="stepsLeft"
            class="rounded-xl border border-amber-300 bg-amber-50 p-5 dark:border-amber-900 dark:bg-amber-950/40"
        >
            <h2 class="font-medium">
                {{ stepsLeft }}
                {{ stepsLeft === 1 ? 'thing' : 'things' }} still to set up
            </h2>
            <p class="text-sm text-muted-foreground">
                Features that need them will not work until they are done.
            </p>
            <ul class="mt-3 divide-y divide-amber-200 dark:divide-amber-900">
                <li
                    v-for="group in missing"
                    :key="group.id"
                    class="flex flex-wrap items-center justify-between gap-3 py-2"
                >
                    <span class="text-sm">
                        <span class="font-medium">{{ group.title }}</span>
                        <span class="text-muted-foreground">
                            — {{ group.description }}</span
                        >
                    </span>
                    <Button size="sm" variant="outline" @click="open(group)"
                        >Set up</Button
                    >
                </li>
                <li
                    v-if="!hasPlans"
                    class="flex flex-wrap items-center justify-between gap-3 py-2"
                >
                    <span class="text-sm">
                        <span class="font-medium">Plans</span>
                        <span class="text-muted-foreground">
                            — Without a default plan, nothing is limited.</span
                        >
                    </span>
                    <Button size="sm" variant="outline" as-child>
                        <Link :href="admin.plans.index()">Create plans</Link>
                    </Button>
                </li>
            </ul>
        </section>
        <p
            v-else
            class="flex items-center gap-2 rounded-xl border border-emerald-300 bg-emerald-50 p-4 text-sm dark:border-emerald-900 dark:bg-emerald-950/40"
        >
            <CircleCheck class="size-4 text-emerald-600" />
            Everything required is set up. Use "Test connection" to check a key
            still works.
        </p>

        <div
            class="flex w-fit max-w-full gap-1 overflow-x-auto rounded-lg border bg-card p-1"
            role="tablist"
        >
            <button
                v-for="item in tabs"
                :key="item.value"
                type="button"
                role="tab"
                :aria-selected="tab === item.value"
                class="flex items-center gap-2 rounded-md px-3 py-1.5 text-sm whitespace-nowrap"
                :class="
                    tab === item.value
                        ? 'bg-primary text-primary-foreground'
                        : 'text-muted-foreground hover:text-foreground'
                "
                @click="tab = item.value"
            >
                <component :is="item.icon" class="size-4" />{{ item.label }}
            </button>
        </div>

        <!-- v-show keeps what was typed when switching tabs. -->
        <div
            class="grid gap-4"
            :class="tab === 'services' ? 'lg:grid-cols-2' : 'max-w-4xl'"
        >
            <SettingsCard
                v-for="group in groups"
                v-show="shown.includes(group)"
                :key="group.id"
                :group="group"
            >
                <Button
                    v-if="group.id === 'resend'"
                    type="button"
                    size="sm"
                    variant="outline"
                    :title="`Sends to ${adminEmail}`"
                    @click="sendTestEmail"
                    ><Send /> Send me a test email</Button
                >
            </SettingsCard>
        </div>
    </div>
</template>
