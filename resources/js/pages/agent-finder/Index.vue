<script setup lang="ts">
import { Head, Link, router, usePoll } from '@inertiajs/vue3';
import {
    AlertCircle,
    Check,
    ExternalLink,
    Loader2,
    Mail,
    Phone,
    Plus,
    Search,
    UserSearch,
} from '@lucide/vue';
import { computed, onMounted, ref, watch } from 'vue';
import EmptyState from '@/components/EmptyState.vue';
import NativeSelect from '@/components/NativeSelect.vue';
import PageHeader from '@/components/PageHeader.vue';
import { Button } from '@/components/ui/button';
import { timeAgo } from '@/lib/format';
import agentFinder from '@/routes/agent-finder';
import prospectRoutes from '@/routes/prospects';

type Agent = {
    place_id: string;
    name: string;
    brokerage: string | null;
    title: string | null;
    team: string | null;
    phone: string | null;
    email: string | null;
    website: string | null;
    profile_url: string | null;
    rating: number | null;
    reviews_count: number | null;
    sales_last_year: number | null;
    city: string | null;
    state: string | null;
    service_areas: string | null;
};

type Status = 'queued' | 'running' | 'completed' | 'failed';

const props = defineProps<{
    searches: {
        id: string;
        where: string;
        status: Status;
        results_count: number;
        added_count: number;
        created_at: string | null;
    }[];
    selected: {
        id: string;
        where: string;
        criteria: { location: string; max_results: number; contact: string };
        status: Status;
        error: string | null;
        results: Agent[];
        existing: string[];
        completed_at: string | null;
    } | null;
    defaults: { location: string };
    allowance: { limit: number | null; used: number };
    available: boolean;
    canEdit: boolean;
}>();

const location = ref(
    props.selected?.criteria.location ?? props.defaults.location,
);
const maxResults = ref(String(props.selected?.criteria.max_results ?? 50));
const contact = ref(props.selected?.criteria.contact ?? 'email');
const searching = ref(false);
const errors = ref<Record<string, string>>({});

const remaining = computed(() =>
    props.allowance.limit === null
        ? null
        : Math.max(0, props.allowance.limit - props.allowance.used),
);

function search(): void {
    searching.value = true;
    router.post(
        agentFinder.store.url(),
        {
            location: location.value,
            max_results: Number(maxResults.value),
            contact: contact.value,
        },
        {
            onError: (bag) => (errors.value = bag),
            onSuccess: () => (errors.value = {}),
            onFinish: () => (searching.value = false),
        },
    );
}

const pending = computed(() =>
    props.searches.some((item) => ['queued', 'running'].includes(item.status)),
);
const { start, stop } = usePoll(
    2500,
    { only: ['searches', 'selected', 'allowance'] },
    { autoStart: false },
);
watch(pending, (value) => (value ? start() : stop()));
onMounted(() => pending.value && start());

const chosen = ref<string[]>([]);
const existing = computed(() => new Set(props.selected?.existing ?? []));
const fresh = computed(() =>
    (props.selected?.results ?? []).filter(
        (agent) => !existing.value.has(agent.place_id),
    ),
);
const allChosen = computed(
    () => fresh.value.length > 0 && chosen.value.length === fresh.value.length,
);

watch(
    () => props.selected?.id,
    () => (chosen.value = []),
);

function toggle(id: string): void {
    chosen.value = chosen.value.includes(id)
        ? chosen.value.filter((item) => item !== id)
        : [...chosen.value, id];
}

function toggleAll(): void {
    chosen.value = allChosen.value
        ? []
        : fresh.value.map((agent) => agent.place_id);
}

const adding = ref(false);

function add(): void {
    if (!props.selected || !chosen.value.length) {
        return;
    }

    adding.value = true;
    router.post(
        agentFinder.add.url(props.selected.id),
        { ids: chosen.value },
        {
            preserveScroll: true,
            onSuccess: () => (chosen.value = []),
            onFinish: () => (adding.value = false),
        },
    );
}

function remove(id: string): void {
    router.delete(agentFinder.destroy.url(id), { preserveScroll: true });
}
</script>

<template>
    <Head title="Agent finder" />

    <div class="flex flex-col gap-5 p-4 sm:p-6">
        <PageHeader
            title="Agent finder"
            :icon="UserSearch"
            tone="sky"
            description="Find real estate agents in a city, with their brokerage and contact details, to pitch virtual tours to."
        >
            <p v-if="remaining !== null" class="text-sm text-muted-foreground">
                {{ remaining }} of {{ allowance.limit }} searches left this
                month
            </p>
        </PageHeader>

        <EmptyState
            v-if="!available"
            :icon="AlertCircle"
            title="Agent search is not set up yet"
            description="An administrator needs to connect the data provider before you can search."
        />

        <template v-else>
            <form
                v-if="canEdit"
                class="grid gap-3 rounded-xl border bg-card p-4 shadow-xs sm:grid-cols-[1fr_9rem_12rem_auto] sm:items-end"
                @submit.prevent="search"
            >
                <label class="grid gap-1.5 text-sm font-medium">
                    City or ZIP code
                    <input
                        v-model="location"
                        required
                        maxlength="160"
                        placeholder="For example, Austin, TX"
                        class="h-9 w-full rounded-lg border border-input bg-card px-3 text-sm font-normal shadow-xs outline-none focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50"
                    />
                    <span v-if="errors.location" class="text-xs text-red-500">{{
                        errors.location
                    }}</span>
                </label>
                <div class="grid gap-1.5 text-sm font-medium">
                    How many
                    <NativeSelect
                        v-model="maxResults"
                        :options="[
                            { value: '20', label: '20 agents' },
                            { value: '50', label: '50 agents' },
                            { value: '100', label: '100 agents' },
                        ]"
                    />
                </div>
                <div class="grid gap-1.5 text-sm font-medium">
                    Keep agents with
                    <NativeSelect
                        v-model="contact"
                        :options="[
                            { value: 'email', label: 'An email address' },
                            { value: 'phone', label: 'A phone number' },
                            { value: 'any', label: 'Any contact details' },
                        ]"
                    />
                </div>
                <Button type="submit" :disabled="searching || pending">
                    <Loader2 v-if="searching || pending" class="animate-spin" />
                    <Search v-else /> Find agents
                </Button>
                <span
                    v-if="errors.limit || errors.entitlement"
                    class="text-xs text-red-500 sm:col-span-4"
                    >{{ errors.limit ?? errors.entitlement }}</span
                >
            </form>

            <div v-if="searches.length" class="flex flex-wrap gap-2 text-sm">
                <div
                    v-for="item in searches.slice(0, 8)"
                    :key="item.id"
                    class="flex items-center rounded-full border text-xs"
                    :class="
                        item.id === selected?.id
                            ? 'border-sky-500 bg-sky-500/10'
                            : 'bg-card'
                    "
                >
                    <Link
                        :href="
                            agentFinder.index.url({
                                query: { search: item.id },
                            })
                        "
                        class="px-3 py-1.5"
                        preserve-scroll
                        >{{ item.where }} · {{ item.results_count }}</Link
                    >
                    <button
                        v-if="
                            canEdit &&
                            !['queued', 'running'].includes(item.status)
                        "
                        type="button"
                        class="pr-2.5 text-muted-foreground hover:text-foreground"
                        :aria-label="`Remove the search for ${item.where}`"
                        @click="remove(item.id)"
                    >
                        ×
                    </button>
                </div>
            </div>

            <template v-if="selected">
                <div
                    v-if="['queued', 'running'].includes(selected.status)"
                    class="flex items-center gap-3 rounded-xl border bg-card p-6 text-sm text-muted-foreground"
                >
                    <Loader2 class="size-5 animate-spin text-sky-500" />
                    Looking up agents in {{ selected.where }}. This can take a
                    minute.
                </div>

                <EmptyState
                    v-else-if="selected.status === 'failed'"
                    :icon="AlertCircle"
                    title="The search did not work"
                    :description="
                        selected.error ?? 'Please try again in a moment.'
                    "
                />

                <EmptyState
                    v-else-if="!selected.results.length"
                    :icon="UserSearch"
                    title="No agents matched"
                    description="Try a bigger city or choose any contact details."
                />

                <template v-else>
                    <div
                        class="flex flex-wrap items-center justify-between gap-3"
                    >
                        <p class="text-sm text-muted-foreground">
                            {{ selected.results.length }} agents in
                            {{ selected.where }}
                            <template v-if="selected.completed_at"
                                >·
                                {{ timeAgo(selected.completed_at) }}</template
                            >
                        </p>
                        <div class="flex items-center gap-2">
                            <Button as-child variant="outline" size="sm">
                                <Link :href="prospectRoutes.index()"
                                    >See prospects</Link
                                >
                            </Button>
                            <Button
                                v-if="canEdit"
                                size="sm"
                                :disabled="!chosen.length || adding"
                                @click="add"
                            >
                                <Loader2 v-if="adding" class="animate-spin" />
                                <Plus v-else />
                                Add {{ chosen.length || '' }} to prospects
                            </Button>
                        </div>
                    </div>

                    <div
                        class="overflow-x-auto rounded-xl border bg-card shadow-xs"
                    >
                        <table class="w-full min-w-[46rem] text-sm">
                            <thead
                                class="border-b bg-muted/40 text-left text-xs text-muted-foreground"
                            >
                                <tr>
                                    <th class="w-10 px-3 py-2.5">
                                        <input
                                            v-if="canEdit && fresh.length"
                                            type="checkbox"
                                            class="size-4 accent-sky-500"
                                            aria-label="Select all new agents"
                                            :checked="allChosen"
                                            @change="toggleAll"
                                        />
                                    </th>
                                    <th class="px-3 py-2.5 font-medium">
                                        Agent
                                    </th>
                                    <th class="px-3 py-2.5 font-medium">
                                        Sales, last year
                                    </th>
                                    <th class="px-3 py-2.5 font-medium">
                                        Contact
                                    </th>
                                </tr>
                            </thead>
                            <tbody>
                                <tr
                                    v-for="agent in selected.results"
                                    :key="agent.place_id"
                                    class="border-b last:border-0"
                                    :class="
                                        existing.has(agent.place_id)
                                            ? 'opacity-60'
                                            : 'cursor-pointer hover:bg-muted/40'
                                    "
                                    @click="
                                        canEdit &&
                                        !existing.has(agent.place_id) &&
                                        toggle(agent.place_id)
                                    "
                                >
                                    <td class="px-3 py-2.5" @click.stop>
                                        <Check
                                            v-if="existing.has(agent.place_id)"
                                            class="size-4 text-emerald-500"
                                            aria-label="Already in prospects"
                                        />
                                        <input
                                            v-else-if="canEdit"
                                            type="checkbox"
                                            class="size-4 accent-sky-500"
                                            :aria-label="`Select ${agent.name}`"
                                            :checked="
                                                chosen.includes(agent.place_id)
                                            "
                                            @change="toggle(agent.place_id)"
                                        />
                                    </td>
                                    <td class="max-w-[20rem] px-3 py-2.5">
                                        <p
                                            class="flex items-center gap-1 truncate font-medium"
                                        >
                                            {{ agent.name }}
                                            <a
                                                v-if="agent.profile_url"
                                                :href="agent.profile_url"
                                                target="_blank"
                                                rel="noopener"
                                                class="text-muted-foreground hover:text-foreground"
                                                :aria-label="`${agent.name}'s profile`"
                                                @click.stop
                                                ><ExternalLink class="size-3.5"
                                            /></a>
                                        </p>
                                        <p
                                            class="truncate text-xs text-muted-foreground"
                                        >
                                            {{
                                                [
                                                    agent.brokerage,
                                                    agent.team,
                                                    agent.city,
                                                ]
                                                    .filter(Boolean)
                                                    .join(' · ')
                                            }}
                                        </p>
                                    </td>
                                    <td class="px-3 py-2.5 tabular-nums">
                                        {{ agent.sales_last_year ?? '—' }}
                                    </td>
                                    <td class="px-3 py-2.5 text-xs">
                                        <p
                                            v-if="agent.email"
                                            class="flex items-center gap-1.5"
                                        >
                                            <Mail class="size-3.5" />
                                            {{ agent.email }}
                                        </p>
                                        <p
                                            v-if="agent.phone"
                                            class="flex items-center gap-1.5"
                                        >
                                            <Phone class="size-3.5" />
                                            {{ agent.phone }}
                                        </p>
                                        <span
                                            v-if="!agent.email && !agent.phone"
                                            class="text-muted-foreground"
                                            >—</span
                                        >
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>

                    <p class="max-w-3xl text-xs text-muted-foreground">
                        Agent details come from public profile pages. When you
                        email them, say who you are, include a way to opt out
                        and stop when someone asks, as the law in your country
                        requires.
                    </p>
                </template>
            </template>

            <EmptyState
                v-else
                :icon="UserSearch"
                title="No searches yet"
                description="Enter a city to see the agents who work there."
            />
        </template>
    </div>
</template>
