<script setup lang="ts">
import { Head, router } from '@inertiajs/vue3';
import {
    CircleAlert,
    CircleCheck,
    CircleDashed,
    CircleSlash,
    HeartPulse as HeaderIcon,
    RefreshCw,
    TriangleAlert,
    WifiOff,
} from '@lucide/vue';
import { computed, ref } from 'vue';
import PageHeader from '@/components/PageHeader.vue';
import { Button } from '@/components/ui/button';
import { Spinner } from '@/components/ui/spinner';
import { timeAgo } from '@/lib/format';
import admin from '@/routes/admin';

type Provider = {
    key: string;
    label: string;
    powers: string;
    required: boolean;
    hasBalance: boolean;
    state: string;
    message: string | null;
    balance: string | null;
    usagePercent: number | null;
    checkedAt: string | null;
    openProblems: number;
};

type ProviderEvent = {
    id: number;
    provider: string;
    kind: string;
    message: string;
    source: string | null;
    occurrences: number;
    occurredAt: string;
    resolved: boolean;
};

const props = defineProps<{
    providers: Provider[];
    events: ProviderEvent[];
    lowDollars: number;
}>();

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Admin', href: admin.dashboard() },
            { title: 'Provider health', href: admin.providerHealth.index() },
        ],
    },
});

const checking = ref<string | null>(null);

const states: Record<
    string,
    { label: string; icon: typeof CircleCheck; tone: string }
> = {
    ok: {
        label: 'Working',
        icon: CircleCheck,
        tone: 'text-emerald-700 bg-emerald-500/10 dark:text-emerald-300',
    },
    low: {
        label: 'Running low',
        icon: TriangleAlert,
        tone: 'text-amber-700 bg-amber-500/10 dark:text-amber-300',
    },
    problem: {
        label: 'Needs attention',
        icon: CircleAlert,
        tone: 'text-red-700 bg-red-500/10 dark:text-red-300',
    },
    unreachable: {
        label: "Can't reach it",
        icon: WifiOff,
        tone: 'text-amber-700 bg-amber-500/10 dark:text-amber-300',
    },
    missing: {
        label: 'Not set up',
        icon: CircleSlash,
        tone: 'text-muted-foreground bg-muted',
    },
    unchecked: {
        label: 'Not checked',
        icon: CircleDashed,
        tone: 'text-muted-foreground bg-muted',
    },
};

const stateOf = (provider: Provider) =>
    states[provider.state] ?? states.unchecked;

const needsAttention = computed(
    () =>
        props.providers.filter(
            (provider) =>
                ['problem', 'low', 'unreachable'].includes(provider.state) ||
                (provider.required && provider.state === 'missing'),
        ).length,
);
const working = computed(
    () => props.providers.filter((provider) => provider.state === 'ok').length,
);

const check = (provider: string | null) => {
    checking.value = provider ?? 'all';
    router.post(
        provider
            ? admin.providerHealth.check.url({ provider })
            : admin.providerHealth.check.url(),
        {},
        {
            preserveScroll: true,
            onFinish: () => (checking.value = null),
        },
    );
};

const toppedUp = (provider: string) =>
    router.post(
        admin.providerHealth.resolve.url({ provider }),
        {},
        { preserveScroll: true },
    );

const kindLabel: Record<string, string> = {
    credit: 'Out of credit',
    key: 'Key refused',
    limit: 'Too many requests',
};
</script>

<template>
    <Head title="Provider health · Admin" />

    <div class="flex flex-1 flex-col gap-6 p-4 md:p-6">
        <PageHeader
            title="Provider health"
            :icon="HeaderIcon"
            tone="emerald"
            description="Whether every outside service the app depends on is working and has credit. Checked automatically every 30 minutes."
        >
            <Button :disabled="checking !== null" @click="check(null)">
                <Spinner v-if="checking === 'all'" />
                <RefreshCw v-else />
                {{ checking === 'all' ? 'Checking…' : 'Check all now' }}
            </Button>
        </PageHeader>

        <div class="flex flex-wrap gap-3 text-sm">
            <span
                class="rounded-full bg-emerald-500/10 px-3 py-1 font-medium text-emerald-700 dark:text-emerald-300"
                >{{ working }} working</span
            >
            <span
                class="rounded-full px-3 py-1 font-medium"
                :class="
                    needsAttention > 0
                        ? 'bg-red-500/10 text-red-700 dark:text-red-300'
                        : 'bg-muted text-muted-foreground'
                "
                >{{ needsAttention }} need attention</span
            >
        </div>

        <div class="grid gap-4 md:grid-cols-2 xl:grid-cols-3">
            <section
                v-for="provider in providers"
                :key="provider.key"
                class="flex flex-col gap-3 rounded-xl border bg-card p-4 shadow-sm"
                :data-test="`provider-${provider.key}`"
            >
                <div class="flex items-start justify-between gap-3">
                    <div class="min-w-0">
                        <h2 class="font-semibold">{{ provider.label }}</h2>
                        <p class="text-xs text-muted-foreground">
                            {{ provider.powers }}
                        </p>
                    </div>
                    <span
                        class="flex shrink-0 items-center gap-1 rounded-full px-2.5 py-1 text-xs font-medium"
                        :class="stateOf(provider).tone"
                    >
                        <component
                            :is="stateOf(provider).icon"
                            class="size-3.5"
                        />
                        {{ stateOf(provider).label }}
                    </span>
                </div>

                <p v-if="provider.message" class="text-sm">
                    {{ provider.message }}
                </p>

                <div v-if="provider.balance" class="space-y-1.5">
                    <p class="text-lg font-semibold tabular-nums">
                        {{ provider.balance }}
                    </p>
                    <div
                        v-if="provider.usagePercent !== null"
                        class="h-2 overflow-hidden rounded-full bg-muted"
                        role="progressbar"
                        :aria-valuenow="Math.round(provider.usagePercent)"
                        aria-valuemin="0"
                        aria-valuemax="100"
                    >
                        <div
                            class="h-full rounded-full"
                            :class="
                                provider.usagePercent >= 100
                                    ? 'bg-red-500'
                                    : provider.usagePercent >= 80
                                      ? 'bg-amber-500'
                                      : 'bg-emerald-500'
                            "
                            :style="{
                                width: `${Math.min(100, provider.usagePercent)}%`,
                            }"
                        />
                    </div>
                </div>
                <p
                    v-else-if="
                        !provider.hasBalance && provider.state !== 'missing'
                    "
                    class="text-xs text-muted-foreground"
                >
                    This service does not share its balance. Failures from real
                    requests are logged below.
                </p>

                <div
                    class="mt-auto flex items-center justify-between gap-2 pt-1"
                >
                    <span class="text-xs text-muted-foreground">
                        {{
                            provider.checkedAt
                                ? `Checked ${timeAgo(provider.checkedAt)}`
                                : 'Never checked'
                        }}
                    </span>
                    <div class="flex gap-2">
                        <Button
                            v-if="provider.openProblems > 0"
                            size="sm"
                            variant="outline"
                            @click="toppedUp(provider.key)"
                            >Topped up</Button
                        >
                        <Button
                            size="sm"
                            variant="outline"
                            :disabled="checking !== null"
                            @click="check(provider.key)"
                        >
                            <Spinner v-if="checking === provider.key" />
                            <RefreshCw v-else />
                            Check
                        </Button>
                    </div>
                </div>
            </section>
        </div>

        <section class="rounded-xl border bg-card shadow-sm">
            <h2 class="border-b p-4 font-medium">Recent problems</h2>
            <p
                v-if="events.length === 0"
                class="p-4 text-sm text-muted-foreground"
                data-test="provider-events-empty"
            >
                No failed requests have been recorded. A request that fails
                because an account is out of credit, a key is refused or a limit
                is hit will show up here.
            </p>
            <div v-else class="overflow-x-auto">
                <table class="w-full min-w-[40rem] text-left text-sm">
                    <thead class="border-b text-xs text-muted-foreground">
                        <tr>
                            <th class="px-4 py-3 font-medium">When</th>
                            <th class="px-4 py-3 font-medium">Provider</th>
                            <th class="px-4 py-3 font-medium">Problem</th>
                            <th class="px-4 py-3 font-medium">Where</th>
                            <th class="px-4 py-3 font-medium">What it said</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr
                            v-for="event in events"
                            :key="event.id"
                            class="border-b align-top last:border-0"
                            :class="{ 'opacity-60': event.resolved }"
                        >
                            <td class="px-4 py-3 whitespace-nowrap">
                                {{ timeAgo(event.occurredAt) }}
                            </td>
                            <td class="px-4 py-3 font-medium">
                                {{ event.provider }}
                            </td>
                            <td class="px-4 py-3 whitespace-nowrap">
                                {{ kindLabel[event.kind] ?? event.kind }}
                                <span
                                    v-if="event.occurrences > 1"
                                    class="text-xs text-muted-foreground"
                                    >×{{ event.occurrences }}</span
                                >
                                <span
                                    v-if="event.resolved"
                                    class="block text-xs text-muted-foreground"
                                    >Marked as fixed</span
                                >
                            </td>
                            <td class="px-4 py-3">{{ event.source ?? '—' }}</td>
                            <td class="px-4 py-3 text-muted-foreground">
                                {{ event.message }}
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </section>
    </div>
</template>
