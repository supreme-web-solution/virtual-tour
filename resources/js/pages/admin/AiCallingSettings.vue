<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import {
    CircleCheck,
    CircleX,
    Loader2,
    PhoneCall,
    Search,
    TriangleAlert,
} from '@lucide/vue';
import { computed, reactive, ref, watch } from 'vue';
import AiCallingNumbersPanel from '@/components/admin/AiCallingNumbersPanel.vue';
import InfoHint from '@/components/InfoHint.vue';
import NativeSelect from '@/components/NativeSelect.vue';
import PageHeader from '@/components/PageHeader.vue';
import PaginationLinks from '@/components/PaginationLinks.vue';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Switch } from '@/components/ui/switch';
import { timeAgo } from '@/lib/format';
import admin from '@/routes/admin';
import aiCalling from '@/routes/admin/ai-calling';
import type { Paginated } from '@/types';

interface Setting {
    key: string;
    type: 'bool' | 'int' | 'float' | 'string';
    group: string;
    label: string;
    hint: string;
    value: unknown;
    customised: boolean;
}

interface WorkspaceRow {
    id: number;
    ulid: string;
    name: string;
    owner: string | null;
    email: string | null;
    enabled: boolean;
    balance: number;
    unlimited: 'default' | 'on' | 'off';
    max_numbers: number | null;
}

interface Failure {
    id: number;
    at: string;
    workspace: string | null;
    summary: string;
    error: string | null;
}

const props = defineProps<{
    settings: Setting[];
    workspaces: Paginated<WorkspaceRow>;
    q: string;
    only: 'all' | 'off';
    off_count: number;
    matching_total: number;
    failures: Paginated<Failure>;
    status: { voice: boolean; numbers: boolean; public_address: boolean };
    sharedActive: number;
    numbersPanel?: {
        sharedMode: boolean;
        ready: boolean;
        problem: string | null;
        numbers: {
            id: number;
            e164: string;
            label: string | null;
            status: string;
            daily_call_limit: number | null;
            calls_today: number;
            last_error: string | null;
        }[];
        free: { e164: string; country: string }[];
        activeCount: number;
    };
}>();

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Admin', href: admin.dashboard() },
            { title: 'AI calling', href: aiCalling.settings() },
        ],
    },
});

const available = computed(
    () => !!props.settings.find((s) => s.key === 'enabled')?.value,
);

const connections = computed(() => [
    {
        label: 'Voice agent service (Retell)',
        ok: props.status.voice,
        fix: 'Add the Retell key under Admin, Settings, AI & services.',
    },
    {
        label: 'Phone numbers (Zernio)',
        ok: props.status.numbers,
        fix: 'Add the Zernio key under Admin, Settings, AI & services.',
    },
    {
        label: 'Public web address',
        ok: props.status.public_address,
        fix: 'Set APP_URL to the live address so call results are sent back. Until then results are fetched every minute.',
    },
]);

function setAvailable(enabled: boolean): void {
    if (
        !enabled &&
        !confirm(
            'Switch AI calling off for everyone? It disappears from every workspace and no calls are placed.',
        )
    ) {
        return;
    }

    router.put(
        aiCalling.settings.update.url(),
        { enabled },
        { preserveScroll: true },
    );
}

const groups = [
    { key: 'plan', title: 'Plan', blurb: 'How calling is paid for.' },
    {
        key: 'numbers',
        title: 'Phone numbers',
        blurb: 'What agencies can do with numbers.',
    },
    {
        key: 'pricing',
        title: 'Pricing',
        blurb: 'How the cost of a call turns into credits.',
    },
    {
        key: 'capacity',
        title: 'Capacity',
        blurb: 'Limits that protect your provider plan.',
    },
];

const sharedMode = computed(
    () => !!props.settings.find((s) => s.key === 'shared_numbers')?.value,
);

// With shared numbers on, customers never buy or hold numbers, so those
// settings would only confuse: they are hidden until shared numbers go off.
const ownNumberKeys = [
    'allow_number_purchase',
    'max_numbers',
    'number_monthly_fee_credits',
];

const editable = computed(() =>
    props.settings.filter(
        (s) =>
            s.key !== 'enabled' &&
            s.key !== 'shared_numbers' &&
            !(sharedMode.value && ownNumberKeys.includes(s.key)),
    ),
);

const numbersOpen = ref(false);

function openNumbers(): void {
    numbersOpen.value = true;
    router.reload({ only: ['numbersPanel'] });
}

function setSharedMode(on: boolean): void {
    if (on && props.sharedActive === 0) {
        // Sharing needs a ready number first, so take them to where they add one.
        openNumbers();

        return;
    }

    router.put(
        aiCalling.numbers.shared.url(),
        { on },
        { preserveScroll: true, only: ['settings', 'sharedActive'] },
    );
}

const form = reactive<Record<string, string | boolean>>({});

watch(
    () => props.settings,
    (settings) => {
        for (const setting of settings) {
            form[setting.key] =
                setting.type === 'bool'
                    ? Boolean(setting.value)
                    : String(setting.value ?? '');
        }
    },
    { immediate: true },
);

const saving = ref(false);

function save(): void {
    saving.value = true;

    // Shared numbers saves on its own, because it needs a ready number first.
    const { shared_numbers: _shared, ...rest } = form;

    router.put(
        aiCalling.settings.update.url(),
        { ...rest },
        {
            preserveScroll: true,
            onFinish: () => (saving.value = false),
        },
    );
}

const search = ref(props.q);

function find(only: 'all' | 'off' = props.only): void {
    router.get(
        aiCalling.settings.url(),
        {
            ...(search.value ? { q: search.value } : {}),
            ...(only === 'off' && !search.value ? { only } : {}),
        },
        { preserveScroll: true, preserveState: true },
    );
}

const plans = reactive<
    Record<number, { unlimited: string; max_numbers: string | number }>
>({});

watch(
    () => props.workspaces,
    (workspaces) => {
        for (const w of workspaces.data) {
            plans[w.id] = {
                unlimited: w.unlimited,
                max_numbers: w.max_numbers ?? '',
            };
        }
    },
    { immediate: true },
);

function setEnabled(workspace: WorkspaceRow, enabled: boolean): void {
    router.put(
        aiCalling.workspaces.update.url(workspace.ulid),
        {
            enabled,
            unlimited: plans[workspace.id].unlimited,
            max_numbers:
                plans[workspace.id].max_numbers === ''
                    ? null
                    : plans[workspace.id].max_numbers,
        },
        { preserveScroll: true },
    );
}

function savePlan(workspace: WorkspaceRow): void {
    const plan = plans[workspace.id];

    router.put(
        aiCalling.workspaces.update.url(workspace.ulid),
        {
            unlimited: plan.unlimited,
            max_numbers: plan.max_numbers === '' ? null : plan.max_numbers,
        },
        { preserveScroll: true },
    );
}

const fieldClass =
    'h-9 w-full rounded-md border border-input bg-card px-3 text-sm shadow-xs outline-none focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50 dark:bg-input/30';
</script>

<template>
    <Head title="AI calling · Admin" />

    <div class="flex flex-1 flex-col gap-6 p-4 md:p-6">
        <PageHeader
            title="AI calling"
            :icon="PhoneCall"
            description="Switch calling on, set what it costs and decide which workspaces can use it."
        >
            <template #actions>
                <Button variant="outline" @click="openNumbers">
                    <PhoneCall /> Calling numbers
                </Button>
            </template>
        </PageHeader>

        <section class="grid gap-3 sm:grid-cols-3">
            <div
                v-for="c in connections"
                :key="c.label"
                class="flex items-start gap-3 rounded-xl border bg-card p-4 shadow-xs"
            >
                <component
                    :is="c.ok ? CircleCheck : CircleX"
                    class="mt-0.5 size-5 shrink-0"
                    :class="c.ok ? 'text-emerald-500' : 'text-amber-500'"
                />
                <div class="min-w-0 text-sm">
                    <p class="font-medium">{{ c.label }}</p>
                    <p class="text-muted-foreground">
                        {{ c.ok ? 'Connected.' : c.fix }}
                    </p>
                </div>
            </div>
        </section>

        <section
            class="flex flex-wrap items-center justify-between gap-4 rounded-xl border bg-card p-4 shadow-xs"
        >
            <div>
                <h2 class="font-medium">AI calling is available</h2>
                <p class="text-sm text-muted-foreground">
                    When off, it disappears from every workspace and no calls
                    are placed.
                </p>
            </div>
            <Switch
                :model-value="available"
                aria-label="AI calling available"
                @update:model-value="setAvailable(Boolean($event))"
            />
        </section>

        <form class="grid gap-4 lg:grid-cols-2" @submit.prevent="save">
            <section
                v-for="group in groups"
                :key="group.key"
                class="space-y-4 rounded-xl border bg-card p-4 shadow-xs"
            >
                <div>
                    <h2 class="font-medium">{{ group.title }}</h2>
                    <p class="text-sm text-muted-foreground">
                        {{ group.blurb }}
                    </p>
                </div>
                <template v-if="group.key === 'numbers'">
                    <div
                        class="rounded-lg border bg-muted/30 p-3 text-sm"
                        data-test="shared-numbers-card"
                    >
                        <div class="flex items-start justify-between gap-4">
                            <div>
                                <p class="font-medium">
                                    Who supplies the numbers
                                </p>
                                <p class="text-muted-foreground">
                                    {{
                                        sharedMode
                                            ? 'You do. Every workspace calls from the numbers you set up, and customers cannot buy their own.'
                                            : 'Each workspace gets its own numbers. Turn this on to run one set of numbers for everyone instead.'
                                    }}
                                </p>
                            </div>
                            <Switch
                                :model-value="sharedMode"
                                aria-label="Everyone uses the shared numbers"
                                @update:model-value="
                                    setSharedMode(Boolean($event))
                                "
                            />
                        </div>
                        <Button
                            type="button"
                            size="sm"
                            variant="outline"
                            class="mt-3"
                            @click="openNumbers"
                        >
                            Manage shared numbers ({{ sharedActive }} ready)
                        </Button>
                    </div>
                </template>
                <div
                    v-for="s in editable.filter((x) => x.group === group.key)"
                    :key="s.key"
                    class="grid gap-1.5"
                >
                    <template v-if="s.type === 'bool'">
                        <div class="flex items-center justify-between gap-4">
                            <span
                                class="flex items-center gap-1.5 text-sm font-medium"
                                >{{ s.label }} <InfoHint :text="s.hint"
                            /></span>
                            <Switch
                                :model-value="Boolean(form[s.key])"
                                :aria-label="s.label"
                                @update:model-value="
                                    form[s.key] = Boolean($event)
                                "
                            />
                        </div>
                    </template>
                    <label v-else class="grid gap-1.5 text-sm font-medium">
                        <span class="flex items-center gap-1.5"
                            >{{ s.label }} <InfoHint :text="s.hint"
                        /></span>
                        <input
                            v-model="form[s.key] as string"
                            :type="s.type === 'string' ? 'text' : 'number'"
                            step="any"
                            min="0"
                            :class="fieldClass"
                            class="font-normal"
                        />
                    </label>
                </div>
            </section>

            <div class="lg:col-span-2">
                <Button type="submit" :disabled="saving">
                    <Loader2 v-if="saving" class="animate-spin" />
                    Save settings
                </Button>
            </div>
        </form>

        <section class="space-y-3">
            <div class="flex flex-wrap items-end justify-between gap-3">
                <div>
                    <h2 class="font-medium">Workspaces</h2>
                    <p class="text-sm text-muted-foreground">
                        Switch calling off for a workspace, give it unlimited
                        calling or change how many numbers it can have.
                    </p>
                </div>
                <form class="flex items-center gap-2" @submit.prevent="find()">
                    <div class="relative">
                        <Search
                            class="pointer-events-none absolute top-1/2 left-2.5 size-4 -translate-y-1/2 text-muted-foreground"
                        />
                        <input
                            v-model="search"
                            placeholder="Search by workspace or owner"
                            :class="fieldClass"
                            class="w-64 pl-8"
                        />
                    </div>
                    <Button type="submit" variant="outline">Search</Button>
                    <Button
                        v-if="off_count > 0 || only === 'off'"
                        type="button"
                        variant="ghost"
                        @click="find(only === 'off' ? 'all' : 'off')"
                        >{{
                            only === 'off'
                                ? 'Show all'
                                : `Switched off (${off_count})`
                        }}</Button
                    >
                </form>
            </div>

            <div class="overflow-x-auto rounded-xl border bg-card">
                <table class="w-full min-w-[720px] text-sm">
                    <thead class="border-b text-left text-muted-foreground">
                        <tr>
                            <th class="px-4 py-2.5 font-medium">Workspace</th>
                            <th class="px-4 py-2.5 font-medium">Credits</th>
                            <th class="px-4 py-2.5 font-medium">Calling</th>
                            <th class="px-4 py-2.5 font-medium">Numbers</th>
                            <th class="px-4 py-2.5 text-right font-medium">
                                On
                            </th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr
                            v-for="w in workspaces.data"
                            :key="w.id"
                            class="border-b last:border-0"
                        >
                            <td class="px-4 py-3">
                                <p class="font-medium">{{ w.name }}</p>
                                <p class="text-xs text-muted-foreground">
                                    {{ w.owner }} · {{ w.email }}
                                </p>
                            </td>
                            <td class="px-4 py-3 tabular-nums">
                                {{ w.balance.toLocaleString() }}
                            </td>
                            <td class="px-4 py-3">
                                <NativeSelect
                                    v-model="plans[w.id].unlimited"
                                    :options="[
                                        {
                                            value: 'default',
                                            label: 'Platform default',
                                        },
                                        { value: 'on', label: 'Unlimited' },
                                        { value: 'off', label: 'Uses credits' },
                                    ]"
                                    class="w-40"
                                    @update:model-value="savePlan(w)"
                                />
                            </td>
                            <td class="px-4 py-3">
                                <input
                                    v-model="plans[w.id].max_numbers"
                                    type="number"
                                    min="0"
                                    placeholder="Default"
                                    :class="fieldClass"
                                    class="w-24"
                                    @change="savePlan(w)"
                                />
                            </td>
                            <td class="px-4 py-3 text-right">
                                <Switch
                                    :model-value="w.enabled"
                                    :aria-label="`AI calling for ${w.name}`"
                                    @update:model-value="
                                        setEnabled(w, Boolean($event))
                                    "
                                />
                            </td>
                        </tr>
                        <tr v-if="!workspaces.data.length">
                            <td
                                colspan="5"
                                class="px-4 py-10 text-center text-muted-foreground"
                            >
                                No workspace matches.
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
            <PaginationLinks :paginator="workspaces" />
        </section>

        <section class="space-y-3">
            <div>
                <h2 class="flex items-center gap-2 font-medium">
                    <TriangleAlert class="size-4 text-amber-500" /> Recent
                    problems
                </h2>
                <p class="text-sm text-muted-foreground">
                    Things that went wrong for workspaces. They never see these,
                    so this is where they are noticed.
                </p>
            </div>
            <ul
                v-if="failures.data.length"
                class="divide-y rounded-xl border bg-card"
            >
                <li v-for="f in failures.data" :key="f.id" class="p-3 text-sm">
                    <p class="font-medium">{{ f.summary }}</p>
                    <p class="text-xs text-muted-foreground">
                        {{ f.workspace ?? 'Platform' }} ·
                        {{ timeAgo(f.at) }}
                    </p>
                    <p v-if="f.error" class="mt-1 text-xs text-rose-600">
                        {{ f.error }}
                    </p>
                </li>
            </ul>
            <p
                v-else
                class="rounded-xl border border-dashed p-8 text-center text-sm text-muted-foreground"
            >
                Nothing has gone wrong.
            </p>
            <PaginationLinks :paginator="failures" />
        </section>

        <Dialog v-model:open="numbersOpen">
            <DialogContent class="max-h-[90vh] overflow-y-auto sm:max-w-2xl">
                <DialogHeader>
                    <DialogTitle>Shared calling numbers</DialogTitle>
                    <DialogDescription>
                        Numbers you set up here are the ones every workspace
                        calls from while shared numbers are on.
                    </DialogDescription>
                </DialogHeader>
                <AiCallingNumbersPanel
                    v-if="numbersPanel"
                    v-bind="numbersPanel"
                />
                <div
                    v-else
                    class="flex items-center justify-center py-12 text-muted-foreground"
                >
                    <Loader2 class="size-5 animate-spin" />
                </div>
            </DialogContent>
        </Dialog>
    </div>
</template>
