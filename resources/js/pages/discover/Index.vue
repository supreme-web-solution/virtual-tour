<script setup lang="ts">
import { Head, Link, router, usePoll } from '@inertiajs/vue3';
import {
    AlertCircle,
    ArrowRight,
    Check,
    Globe,
    Loader2,
    MapPin,
    Phone,
    Plus,
    Radar as HeaderIcon,
    RotateCw,
    Search,
    SearchX,
    Star,
} from '@lucide/vue';
import { computed, onMounted, ref, watch } from 'vue';
import { BUSINESS_TYPES } from '@/components/discover/businessTypes';
import ProspectingSteps from '@/components/crm/ProspectingSteps.vue';
import SearchDialog from '@/components/discover/SearchDialog.vue';
import type {
    SearchCriteria,
    SearchResult,
    SearchStatus,
    SearchSummary,
    SelectedSearch,
} from '@/components/discover/types';
import EmptyState from '@/components/EmptyState.vue';
import PageHeader from '@/components/PageHeader.vue';
import { Button } from '@/components/ui/button';
import WorkingState from '@/components/WorkingState.vue';
import { timeAgo } from '@/lib/format';
import discoverRoutes from '@/routes/discover';
import prospectRoutes from '@/routes/prospects';
import type { Option } from '@/types';

const props = defineProps<{
    searches: SearchSummary[];
    selected: SelectedSearch | null;
    categories: Option[];
    defaults: { category: string; location: string };
    allowance: { limit: number | null; used: number };
    available: boolean;
    canEdit: boolean;
}>();

const remaining = computed(() =>
    props.allowance.limit === null
        ? null
        : Math.max(0, props.allowance.limit - props.allowance.used),
);

// Search dialog
const blank = (): SearchCriteria => ({
    terms: BUSINESS_TYPES.filter(
        (type) => type.market === props.defaults.category,
    )
        .slice(0, 1)
        .map((type) => type.query),
    location: props.defaults.location,
    max_results: 20,
    min_rating: null,
    min_reviews: null,
    website: 'any',
});
const searching = ref(false);
const initial = ref<SearchCriteria>(blank());

function newSearch(criteria: Partial<SearchCriteria> = {}): void {
    initial.value = { ...blank(), ...criteria };
    searching.value = true;
}

const recentLocations = computed(() =>
    [...new Set(props.searches.map((item) => item.where))].slice(0, 4),
);

const quickStarts = [
    { label: 'Hotels', keyword: 'hotels' },
    { label: 'Real estate agencies', keyword: 'real estate agencies' },
    { label: 'Wedding venues', keyword: 'wedding venues' },
    { label: 'Gyms', keyword: 'gyms' },
    { label: 'Car dealerships', keyword: 'car dealerships' },
];

// Keep checking while a search is running.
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

function open(id: string): void {
    router.get(
        discoverRoutes.index.url(),
        { search: id },
        { preserveScroll: true, preserveState: true, only: ['selected'] },
    );
}

// Results
const chosen = ref<string[]>([]);
const existing = computed(() => new Set(props.selected?.existing ?? []));

const filters: {
    value: string;
    label: string;
    matches: (result: SearchResult) => boolean;
}[] = [
    { value: 'all', label: 'All', matches: () => true },
    {
        value: 'new',
        label: 'Not added yet',
        matches: (result) => !existing.value.has(result.place_id),
    },
    {
        value: 'no_website',
        label: 'No website',
        matches: (result) => !result.website,
    },
    {
        value: 'email',
        label: 'Has email',
        matches: (result) => Boolean(result.email),
    },
];
const filter = ref('all');
const counts = computed(() =>
    Object.fromEntries(
        filters.map((item) => [
            item.value,
            (props.selected?.results ?? []).filter(item.matches).length,
        ]),
    ),
);
const visible = computed(() =>
    (props.selected?.results ?? []).filter(
        filters.find((item) => item.value === filter.value)!.matches,
    ),
);
// "Select all" means all that are on screen.
const fresh = computed(() =>
    visible.value.filter((result) => !existing.value.has(result.place_id)),
);

watch(
    () => props.selected?.id,
    () => {
        chosen.value = [];
        filter.value = 'all';
    },
);
watch(
    () => props.selected?.existing,
    () => (chosen.value = chosen.value.filter((id) => !existing.value.has(id))),
);

const allChosen = computed(
    () =>
        fresh.value.length > 0 &&
        fresh.value.every((result) => chosen.value.includes(result.place_id)),
);

function toggleAll(): void {
    const shown = fresh.value.map((result) => result.place_id);

    chosen.value = allChosen.value
        ? chosen.value.filter((id) => !shown.includes(id))
        : [...new Set([...chosen.value, ...shown])];
}

function toggle(id: string): void {
    chosen.value = chosen.value.includes(id)
        ? chosen.value.filter((item) => item !== id)
        : [...chosen.value, id];
}

const adding = ref(false);

function add(): void {
    if (!props.selected || !chosen.value.length) {
        return;
    }

    adding.value = true;
    router.post(
        discoverRoutes.add.url(props.selected.id),
        { place_ids: chosen.value },
        {
            preserveScroll: true,
            onSuccess: () => (chosen.value = []),
            onFinish: () => (adding.value = false),
        },
    );
}

const statusLabel: Record<SearchStatus, string> = {
    queued: 'Waiting to start',
    running: 'Searching…',
    completed: 'Done',
    failed: 'Failed',
};
</script>

<template>
    <Head title="Find businesses" />

    <div class="flex flex-col gap-5 p-4 sm:p-6">
        <PageHeader
            title="Find businesses"
            :icon="HeaderIcon"
            tone="sky"
            description="Search Google Maps for businesses that could use a virtual tour, then add the best ones to your prospects."
        >
            <div class="flex flex-wrap items-center gap-3">
                <p
                    v-if="remaining !== null"
                    class="text-sm text-muted-foreground"
                >
                    <span class="font-medium text-foreground">{{
                        remaining
                    }}</span>
                    of {{ allowance.limit }} searches left this month
                </p>
                <Button v-if="canEdit" @click="newSearch()"
                    ><Search /> New search</Button
                >
            </div>
        </PageHeader>

        <ProspectingSteps current="find" />

        <div
            v-if="!available"
            class="flex gap-3 rounded-xl border border-amber-500/30 bg-amber-500/5 p-4 text-sm"
        >
            <AlertCircle class="size-5 shrink-0 text-amber-500" />
            <div>
                <p class="font-medium">Business search isn't set up yet</p>
                <p class="text-muted-foreground">
                    It needs a Mindcase API key on the server
                    (<code>MINDCASE_API_KEY</code>). Until then you can still
                    add prospects by hand or import a CSV.
                </p>
            </div>
        </div>

        <nav
            v-if="searches.length"
            class="space-y-2"
            aria-label="Recent searches"
        >
            <h2 class="text-sm font-medium text-muted-foreground">
                Recent searches
            </h2>
            <div class="-mx-1 flex snap-x gap-2 overflow-x-auto px-1 pb-2">
                <button
                    v-for="item in searches"
                    :key="item.id"
                    type="button"
                    class="w-60 shrink-0 snap-start rounded-xl border bg-card p-3 text-left text-sm shadow-xs transition hover:border-foreground/30"
                    :class="
                        selected?.id === item.id
                            ? 'border-primary ring-2 ring-primary/30'
                            : ''
                    "
                    :aria-current="selected?.id === item.id"
                    @click="open(item.id)"
                >
                    <p class="truncate font-medium first-letter:uppercase">
                        {{ item.what }}
                    </p>
                    <p class="truncate text-xs text-muted-foreground">
                        {{ item.where }}
                    </p>
                    <p
                        class="mt-2 flex items-center justify-between gap-2 text-xs"
                    >
                        <span
                            class="inline-flex items-center gap-1 rounded-full px-2 py-0.5"
                            :class="{
                                'bg-sky-500/15 text-sky-700 dark:text-sky-300':
                                    item.status === 'queued' ||
                                    item.status === 'running',
                                'bg-emerald-500/15 text-emerald-700 dark:text-emerald-300':
                                    item.status === 'completed',
                                'bg-destructive/10 text-destructive':
                                    item.status === 'failed',
                            }"
                        >
                            <Loader2
                                v-if="
                                    item.status === 'queued' ||
                                    item.status === 'running'
                                "
                                class="size-3 animate-spin"
                            />
                            <template v-if="item.status === 'completed'"
                                >{{ item.results_count }} found<template
                                    v-if="item.added_count"
                                    >, {{ item.added_count }} added</template
                                ></template
                            >
                            <template v-else>{{
                                statusLabel[item.status]
                            }}</template>
                        </span>
                        <span class="text-muted-foreground">{{
                            timeAgo(item.created_at)
                        }}</span>
                    </p>
                </button>
            </div>
        </nav>

        <!-- Results -->
        <section class="min-w-0 space-y-3">
            <EmptyState
                v-if="!selected"
                :icon="HeaderIcon"
                title="Find your next clients"
                description="Pick a kind of business and a city. We bring back names, ratings, phone numbers and who has no website yet."
            >
                <div v-if="canEdit" class="flex flex-col items-center gap-4">
                    <Button size="lg" @click="newSearch()"
                        ><Search /> Start your first search</Button
                    >
                    <div
                        class="flex max-w-lg flex-wrap items-center justify-center gap-1.5"
                    >
                        <span class="text-xs text-muted-foreground"
                            >Or try:</span
                        >
                        <button
                            v-for="item in quickStarts"
                            :key="item.keyword"
                            type="button"
                            class="rounded-full border bg-background px-3 py-1 text-xs hover:border-foreground/30 hover:bg-muted"
                            @click="newSearch({ terms: [item.keyword] })"
                        >
                            {{ item.label }}
                        </button>
                    </div>
                </div>
            </EmptyState>

            <template v-else>
                <div class="flex flex-wrap items-center gap-3">
                    <div class="min-w-0">
                        <h2 class="truncate font-medium first-letter:uppercase">
                            {{ selected.what }} in {{ selected.where }}
                        </h2>
                        <p
                            v-if="selected.status === 'completed'"
                            class="text-xs text-muted-foreground"
                        >
                            {{ selected.results.length }} businesses ·
                            {{ existing.size }} already in your prospects
                        </p>
                    </div>
                    <div class="ml-auto flex flex-wrap gap-2">
                        <Button
                            v-if="
                                canEdit &&
                                (selected.status === 'completed' ||
                                    selected.status === 'failed')
                            "
                            variant="outline"
                            @click="newSearch(selected.criteria)"
                            ><RotateCw /> Change and search again</Button
                        >
                        <Button
                            v-if="
                                canEdit &&
                                selected.status === 'completed' &&
                                selected.results.length
                            "
                            :disabled="!chosen.length || adding"
                            @click="add"
                        >
                            <Loader2 v-if="adding" class="animate-spin" />
                            <Plus v-else />
                            {{
                                chosen.length
                                    ? `Add ${chosen.length} to prospects`
                                    : 'Tick the ones you want'
                            }}
                        </Button>
                    </div>
                </div>

                <div
                    v-if="
                        selected.status === 'completed' &&
                        selected.results.length
                    "
                    class="flex flex-wrap gap-1.5"
                >
                    <button
                        v-for="item in filters"
                        :key="item.value"
                        type="button"
                        class="rounded-full border px-3 py-1 text-sm transition-colors"
                        :class="
                            filter === item.value
                                ? 'border-primary bg-primary text-primary-foreground'
                                : 'bg-card text-muted-foreground hover:text-foreground'
                        "
                        :aria-pressed="filter === item.value"
                        @click="filter = item.value"
                    >
                        {{ item.label }}
                        <span class="opacity-70">{{ counts[item.value] }}</span>
                    </button>
                </div>

                <WorkingState
                    v-if="['queued', 'running'].includes(selected.status)"
                    :key="selected.id"
                    :icon="HeaderIcon"
                    :title="`Looking for ${selected.what} in ${selected.where}`"
                    :steps="[
                        'Opening Google Maps…',
                        'Collecting businesses in the area…',
                        'Reading ratings and reviews…',
                        'Picking up phone numbers and emails…',
                        'Checking who has a website…',
                        'Still going. Larger searches take a few minutes.',
                    ]"
                    hint="You can leave this page. The results will be waiting under Recent searches."
                >
                    <p
                        v-if="selected.progress.terms.length > 1"
                        class="text-sm font-medium"
                    >
                        Kind {{ selected.progress.step + 1 }} of
                        {{ selected.progress.terms.length }}:
                        {{ selected.progress.terms[selected.progress.step] }}
                    </p>
                </WorkingState>

                <EmptyState
                    v-else-if="selected.status === 'failed'"
                    :icon="AlertCircle"
                    title="That search did not finish"
                    :description="selected.error ?? 'Please try again.'"
                >
                    <Button v-if="canEdit" @click="newSearch(selected.criteria)"
                        ><RotateCw /> Try again</Button
                    >
                </EmptyState>

                <EmptyState
                    v-else-if="!selected.results.length"
                    :icon="SearchX"
                    title="Nothing matched"
                    description="Try a bigger city, another kind of business, or fewer filters."
                >
                    <Button v-if="canEdit" @click="newSearch(selected.criteria)"
                        ><RotateCw /> Change and search again</Button
                    >
                </EmptyState>

                <p
                    v-else-if="!visible.length"
                    class="rounded-xl border border-dashed p-10 text-center text-sm text-muted-foreground"
                >
                    No businesses in this filter.
                </p>

                <div
                    v-else
                    class="overflow-x-auto rounded-xl border bg-card shadow-xs"
                >
                    <table class="w-full min-w-[44rem] text-sm">
                        <thead
                            class="border-b bg-muted/40 text-left text-xs text-muted-foreground"
                        >
                            <tr>
                                <th class="w-10 px-3 py-2.5">
                                    <input
                                        v-if="canEdit && fresh.length"
                                        type="checkbox"
                                        class="size-4 accent-sky-500"
                                        aria-label="Select all new businesses"
                                        :checked="allChosen"
                                        @change="toggleAll"
                                    />
                                </th>
                                <th class="px-3 py-2.5 font-medium">
                                    Business
                                </th>
                                <th class="px-3 py-2.5 font-medium">Rating</th>
                                <th class="px-3 py-2.5 font-medium">Website</th>
                                <th class="px-3 py-2.5 font-medium">Contact</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr
                                v-for="result in visible"
                                :key="result.place_id"
                                class="border-b last:border-0"
                                :class="[
                                    existing.has(result.place_id)
                                        ? 'opacity-60'
                                        : 'cursor-pointer hover:bg-muted/40',
                                    chosen.includes(result.place_id)
                                        ? 'bg-sky-500/5'
                                        : '',
                                ]"
                                @click="
                                    canEdit &&
                                    !existing.has(result.place_id) &&
                                    toggle(result.place_id)
                                "
                            >
                                <td class="px-3 py-2.5" @click.stop>
                                    <Check
                                        v-if="existing.has(result.place_id)"
                                        class="size-4 text-emerald-500"
                                        aria-label="Already in prospects"
                                    />
                                    <input
                                        v-else-if="canEdit"
                                        type="checkbox"
                                        class="size-4 accent-sky-500"
                                        :aria-label="`Select ${result.name}`"
                                        :checked="
                                            chosen.includes(result.place_id)
                                        "
                                        @change="toggle(result.place_id)"
                                    />
                                </td>
                                <td class="max-w-[18rem] px-3 py-2.5">
                                    <p class="truncate font-medium">
                                        {{ result.name }}
                                    </p>
                                    <p
                                        class="flex items-center gap-1 truncate text-xs text-muted-foreground"
                                    >
                                        {{ result.type }}
                                        <template
                                            v-if="result.type && result.city"
                                            >·</template
                                        >
                                        {{ result.city }}
                                        <a
                                            v-if="result.maps_url"
                                            :href="result.maps_url"
                                            target="_blank"
                                            rel="noopener"
                                            class="ml-1 hover:text-foreground"
                                            :aria-label="`${result.name} on Google Maps`"
                                            @click.stop
                                            ><MapPin class="size-3.5"
                                        /></a>
                                    </p>
                                </td>
                                <td class="px-3 py-2.5 whitespace-nowrap">
                                    <span
                                        v-if="result.rating !== null"
                                        class="inline-flex items-center gap-1"
                                        ><Star
                                            class="size-3.5 fill-amber-400 text-amber-400"
                                        />{{ result.rating.toFixed(1) }}
                                        <span
                                            class="text-xs text-muted-foreground"
                                            >({{
                                                result.reviews_count ?? 0
                                            }})</span
                                        ></span
                                    >
                                    <span v-else class="text-muted-foreground"
                                        >—</span
                                    >
                                </td>
                                <td class="px-3 py-2.5">
                                    <a
                                        v-if="result.website"
                                        :href="result.website"
                                        target="_blank"
                                        rel="noopener"
                                        class="inline-flex max-w-[12rem] items-center gap-1 truncate text-muted-foreground hover:text-foreground"
                                        @click.stop
                                        ><Globe class="size-3.5 shrink-0" />
                                        {{
                                            result.website
                                                .replace(
                                                    /^https?:\/\/(www\.)?/,
                                                    '',
                                                )
                                                .replace(/\/$/, '')
                                        }}</a
                                    >
                                    <span
                                        v-else
                                        class="rounded-full bg-emerald-500/10 px-2 py-0.5 text-xs text-emerald-600 dark:text-emerald-400"
                                        >No website</span
                                    >
                                </td>
                                <td
                                    class="px-3 py-2.5 whitespace-nowrap text-muted-foreground"
                                >
                                    <span
                                        v-if="result.phone"
                                        class="inline-flex items-center gap-1"
                                        ><Phone class="size-3.5" />{{
                                            result.phone
                                        }}</span
                                    >
                                    <template v-else>—</template>
                                    <p
                                        v-if="result.email"
                                        class="truncate text-xs"
                                    >
                                        {{ result.email }}
                                    </p>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>

                <div
                    v-if="selected.status === 'completed' && existing.size"
                    class="flex flex-wrap items-center justify-between gap-3 rounded-xl border border-emerald-500/30 bg-emerald-500/10 p-4"
                    role="status"
                >
                    <div>
                        <p class="text-sm font-medium">
                            {{ existing.size }} of these
                            {{ existing.size === 1 ? 'is' : 'are' }} in your
                            prospects
                        </p>
                        <p class="text-xs text-muted-foreground">
                            Next: contact them and send a proposal.
                        </p>
                    </div>
                    <Button as-child>
                        <Link :href="prospectRoutes.index()"
                            >Open prospects <ArrowRight
                        /></Link>
                    </Button>
                </div>
            </template>
        </section>

        <SearchDialog
            v-model:open="searching"
            :initial="initial"
            :recent-locations="recentLocations"
            :remaining="remaining"
            :available="available"
        />
    </div>
</template>
