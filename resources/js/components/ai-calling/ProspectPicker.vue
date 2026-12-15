<script setup lang="ts">
import { Link, usePage } from '@inertiajs/vue3';
import {
    computed,
    onBeforeUnmount,
    onMounted,
    reactive,
    ref,
    watch,
} from 'vue';
import AppSelect from '@/components/ai-calling/AppSelect.vue';
import { Button } from '@/components/ui/button';
import { useAiCallingUrl } from '@/lib/aiCalling';
import type { ProspectSelection, PickableProspect } from '@/lib/aiCalling';
import { jsonRequest } from '@/lib/jsonRequest';
import { Check, Search, Users } from '@lucide/vue';

const props = defineProps<{
    /** Prospects that were ticked elsewhere; kept at the top of the list. */
    pinned?: PickableProspect[];
}>();
const model = defineModel<ProspectSelection>({ required: true });

interface Page {
    people: PickableProspect[];
    next: number | null;
    total: number;
    searches: { id: number; name: string; ready: number }[] | null;
    statuses: { value: string; label: string }[] | null;
}

const url = useAiCallingUrl();
const page = usePage();
const filters = reactive({
    search: '',
    search_id: '' as number | string,
    status: '',
    no_email: false,
    has_preview: false,
    not_called: false,
});
const toggles = [
    { key: 'no_email', label: 'No email' },
    { key: 'has_preview', label: 'Has a website preview' },
    { key: 'not_called', label: 'Not reached yet' },
] as const;

const rows = ref<PickableProspect[]>([]);
const total = ref(0);
const next = ref<number | null>(null);
const searches = ref<NonNullable<Page['searches']>>([]);
const statuses = ref<NonNullable<Page['statuses']>>([]);
const loading = ref(true);
const error = ref('');

/** Only the filters that are switched on. */
const active = () =>
    Object.fromEntries(
        Object.entries(filters).filter(([, value]) => value !== '' && value),
    ) as ProspectSelection['filters'];
const filtered = computed(() => Object.keys(active() ?? {}).length > 0);

// A reply to an older question is thrown away.
let latest = 0;

async function load(from = 1) {
    const mine = ++latest;
    loading.value = true;
    error.value = '';
    const query = new URLSearchParams({ page: String(from) });

    for (const [key, value] of Object.entries(active() ?? {})) {
        query.set(key, value === true ? '1' : String(value));
    }

    const res = await jsonRequest<Page>(url(`/prospects?${query}`));

    if (mine !== latest) {
        return;
    }

    loading.value = false;

    if (!res.ok) {
        error.value = res.message;

        return;
    }

    rows.value =
        from === 1 ? res.data.people : [...rows.value, ...res.data.people];
    total.value = res.data.total;
    next.value = res.data.next;
    searches.value = res.data.searches ?? searches.value;
    statuses.value = res.data.statuses ?? statuses.value;
}

onMounted(() => load());

let timer: ReturnType<typeof setTimeout>;
onBeforeUnmount(() => clearTimeout(timer));

watch(
    () => ({ ...filters }),
    () => {
        // "Everyone" means everyone on screen, so changing the filters unticks it.
        if (model.value.select_all) {
            model.value = {
                select_all: false,
                prospect_ids: [],
                excluded_ids: [],
                filters: {},
            };
        }

        clearTimeout(timer);
        timer = setTimeout(() => load(), 300);
    },
);

const people = computed(() => {
    const pinned = filtered.value ? [] : (props.pinned ?? []);
    const ids = new Set(pinned.map((p) => p.id));

    return [...pinned, ...rows.value.filter((p) => !ids.has(p.id))];
});

const picked = (p: PickableProspect) =>
    !p.blocked &&
    (model.value.select_all
        ? !model.value.excluded_ids.includes(p.id)
        : model.value.prospect_ids.includes(p.id));

const toggled = (ids: number[], id: number) =>
    ids.includes(id) ? ids.filter((x) => x !== id) : [...ids, id];

function toggle(p: PickableProspect) {
    model.value = model.value.select_all
        ? {
              ...model.value,
              excluded_ids: toggled(model.value.excluded_ids, p.id),
          }
        : {
              ...model.value,
              prospect_ids: toggled(model.value.prospect_ids, p.id),
          };
}

function toggleAll() {
    model.value = {
        select_all: !model.value.select_all,
        prospect_ids: [],
        excluded_ids: [],
        filters: model.value.select_all ? {} : active(),
    };
}

const count = computed(() =>
    model.value.select_all
        ? Math.max(0, total.value - model.value.excluded_ids.length)
        : model.value.prospect_ids.length,
);

const leadsUrl = computed(() => '/prospects');
const field =
    'h-9 w-full rounded-lg border bg-background px-3 text-sm outline-none transition focus:border-primary focus:ring-2 focus:ring-primary/20';
const box = (on: boolean) => [
    'flex size-4.5 shrink-0 items-center justify-center rounded border transition',
    on ? 'border-primary bg-primary text-primary-foreground' : 'bg-background',
];
</script>

<template>
    <div class="space-y-3">
        <div class="grid gap-2 sm:grid-cols-3">
            <div class="relative">
                <Search
                    class="pointer-events-none absolute top-2.5 left-3 size-4 text-muted-foreground"
                />
                <input
                    v-model="filters.search"
                    type="search"
                    placeholder="Business, city or category"
                    aria-label="Search prospects"
                    :class="field"
                    class="pl-9"
                    @keydown.enter.prevent
                />
            </div>
            <AppSelect
                v-model="filters.search_id"
                aria-label="Prospect search"
                :class="field"
            >
                <option value="">All prospect searches</option>
                <option v-for="s in searches" :key="s.id" :value="s.id">
                    {{ s.name }} ({{ s.ready }})
                </option>
            </AppSelect>
            <AppSelect
                v-model="filters.status"
                aria-label="Pipeline stage"
                :class="field"
            >
                <option value="">All open stages</option>
                <option v-for="s in statuses" :key="s.value" :value="s.value">
                    {{ s.label }}
                </option>
            </AppSelect>
        </div>
        <div class="flex flex-wrap gap-2">
            <button
                v-for="t in toggles"
                :key="t.key"
                type="button"
                :aria-pressed="filters[t.key]"
                class="inline-flex items-center gap-1.5 rounded-full border px-3 py-1 text-xs font-medium transition"
                :class="
                    filters[t.key]
                        ? 'border-primary bg-primary text-primary-foreground'
                        : 'bg-background text-foreground/70 hover:border-primary/40'
                "
                @click="filters[t.key] = !filters[t.key]"
            >
                <Check v-if="filters[t.key]" class="size-3" />
                {{ t.label }}
            </button>
        </div>

        <div v-if="error" role="alert" class="text-sm text-destructive">
            {{ error }}
            <Button type="button" variant="link" class="px-1" @click="load()"
                >Try again</Button
            >
        </div>

        <div
            v-else-if="loading && !people.length"
            class="space-y-2"
            role="status"
            aria-label="Loading your prospects"
        >
            <div
                v-for="i in 3"
                :key="i"
                class="h-12 animate-pulse rounded-xl bg-muted"
            />
        </div>

        <div
            v-else-if="!people.length"
            class="flex flex-col items-center gap-3 rounded-xl border-2 border-dashed p-6 text-center"
        >
            <Users class="size-6 text-primary" />
            <p class="text-sm font-medium">
                {{
                    filtered
                        ? 'No prospects match these filters'
                        : 'You have no prospects with a phone number yet'
                }}
            </p>
            <Button v-if="!filtered" as-child size="sm"
                ><Link :href="leadsUrl">Go to Prospects</Link></Button
            >
        </div>

        <div v-else class="overflow-hidden rounded-xl border">
            <button
                type="button"
                role="checkbox"
                :aria-checked="model.select_all"
                :disabled="!total"
                class="flex w-full items-center gap-3 border-b bg-muted/40 px-3 py-2.5 text-left text-sm font-semibold"
                @click="toggleAll"
            >
                <span :class="box(model.select_all)"
                    ><Check v-if="model.select_all" class="size-3"
                /></span>
                Select all {{ total.toLocaleString() }}
                {{
                    filtered
                        ? 'matching prospects'
                        : 'prospects with a phone number'
                }}
            </button>
            <ul class="max-h-72 divide-y overflow-y-auto">
                <li v-for="p in people" :key="p.id">
                    <button
                        type="button"
                        role="checkbox"
                        :aria-checked="picked(p)"
                        :disabled="p.blocked"
                        class="flex w-full items-center gap-3 px-3 py-2 text-left hover:bg-muted/60 disabled:cursor-not-allowed disabled:opacity-55"
                        :class="{ 'bg-primary/5': picked(p) }"
                        @click="toggle(p)"
                    >
                        <span :class="box(picked(p))"
                            ><Check v-if="picked(p)" class="size-3"
                        /></span>
                        <span class="min-w-0 flex-1">
                            <span class="block truncate text-sm font-medium">{{
                                p.name
                            }}</span>
                            <span
                                class="block truncate text-xs text-muted-foreground"
                                >{{
                                    [p.category, p.city, p.status]
                                        .filter(Boolean)
                                        .join(' · ')
                                }}</span
                            >
                        </span>
                        <span class="hidden shrink-0 gap-1 sm:flex">
                            <span
                                v-if="!p.has_email"
                                class="rounded-full bg-amber-500/10 px-2 py-0.5 text-xs text-amber-700 dark:text-amber-400"
                                >No email</span
                            >
                        </span>
                        <span
                            class="shrink-0 text-right text-xs text-muted-foreground"
                        >
                            {{ p.number }}
                            <span
                                v-if="p.blocked"
                                class="block text-destructive"
                                >Do not call</span
                            >
                        </span>
                    </button>
                </li>
                <li v-if="next" class="p-2 text-center">
                    <Button
                        type="button"
                        variant="ghost"
                        size="sm"
                        :disabled="loading"
                        @click="load(next)"
                        >{{ loading ? 'Loading…' : 'Show more' }}</Button
                    >
                </li>
            </ul>
        </div>

        <p
            class="text-sm font-medium"
            :class="count ? 'text-primary' : 'text-muted-foreground'"
            aria-live="polite"
        >
            {{ count.toLocaleString() }}
            {{ count === 1 ? 'prospect' : 'prospects' }} chosen
            <span v-if="count > 2000" class="text-destructive">
                · add at most 2,000 at a time</span
            >
        </p>
    </div>
</template>
