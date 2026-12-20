<script setup lang="ts">
import { Head, Link, router, usePoll } from '@inertiajs/vue3';
import {
    AlertCircle,
    Check,
    ExternalLink,
    Globe,
    Loader2,
    Phone,
    Plus,
    Search,
    UserRoundSearch,
} from '@lucide/vue';
import { computed, onMounted, ref, watch } from 'vue';
import { BUSINESS_TYPES } from '@/components/discover/businessTypes';
import DecisionMakerDialog from '@/components/decision-makers/DecisionMakerDialog.vue';
import EmptyState from '@/components/EmptyState.vue';
import PageHeader from '@/components/PageHeader.vue';
import ProgressBorder from '@/components/ProgressBorder.vue';
import { Button } from '@/components/ui/button';
import WorkingState from '@/components/WorkingState.vue';
import { timeAgo } from '@/lib/format';
import decisionMakers from '@/routes/decision-makers';
import prospectRoutes from '@/routes/prospects';

type Person = {
    name: string;
    title: string | null;
    seniority: string | null;
    linkedin_url: string | null;
    location: string | null;
};

type Company = {
    place_id: string;
    name: string;
    city: string | null;
    type: string | null;
    phone: string | null;
    email: string | null;
    website: string | null;
    people: Person[];
};

type Status = 'queued' | 'running' | 'completed' | 'failed';
type Criteria = {
    terms: string[];
    location: string;
    max_results: number;
    people_per_company: number;
};

const props = defineProps<{
    searches: {
        id: string;
        what: string;
        where: string;
        status: Status;
        stage: string;
        results_count: number;
        added_count: number;
        created_at: string | null;
    }[];
    selected: {
        id: string;
        what: string;
        where: string;
        criteria: Criteria;
        status: Status;
        stage: string;
        error: string | null;
        results: Company[];
        existing: string[];
        completed_at: string | null;
    } | null;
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

const blank = (): Criteria => ({
    terms: BUSINESS_TYPES.filter(
        (type) => type.market === props.defaults.category,
    )
        .slice(0, 1)
        .map((type) => type.query),
    location: props.defaults.location,
    max_results: 20,
    people_per_company: 3,
});
const searching = ref(false);
const initial = ref<Criteria>(blank());

const pending = computed(() =>
    props.searches.some((item) => ['queued', 'running'].includes(item.status)),
);

function newSearch(criteria: Partial<Criteria> = {}): void {
    // One search at a time: the next can start once this one finishes.
    if (pending.value) {
        return;
    }

    initial.value = { ...blank(), ...criteria };
    searching.value = true;
}

const recentLocations = computed(() =>
    [...new Set(props.searches.map((item) => item.where))].slice(0, 4),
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
        (company) => !existing.value.has(company.place_id),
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
        : fresh.value.map((company) => company.place_id);
}

const adding = ref(false);

function add(): void {
    if (!props.selected || !chosen.value.length) {
        return;
    }

    adding.value = true;
    router.post(
        decisionMakers.add.url(props.selected.id),
        { place_ids: chosen.value },
        {
            preserveScroll: true,
            onSuccess: () => (chosen.value = []),
            onFinish: () => (adding.value = false),
        },
    );
}

function remove(id: string): void {
    router.delete(decisionMakers.destroy.url(id), { preserveScroll: true });
}
</script>

<template>
    <Head title="Decision makers" />

    <div class="flex flex-col gap-5 p-4 sm:p-6">
        <PageHeader
            title="Decision makers"
            :icon="UserRoundSearch"
            tone="sky"
            description="Find the owners and managers of businesses that could use a virtual tour, so you can pitch the person who decides."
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
                <ProgressBorder
                    v-if="canEdit && available"
                    :active="pending"
                    class="rounded-md"
                >
                    <Button :disabled="pending" @click="newSearch()">
                        <Loader2 v-if="pending" class="animate-spin" />
                        <Search v-else />
                        {{ pending ? 'Searching…' : 'New search' }}
                    </Button>
                </ProgressBorder>
            </div>
        </PageHeader>

        <EmptyState
            v-if="!available"
            :icon="AlertCircle"
            title="Decision maker search is not set up yet"
            description="An administrator needs to connect the data provider before you can search."
        />

        <template v-else>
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
                            decisionMakers.index.url({
                                query: { search: item.id },
                            })
                        "
                        class="px-3 py-1.5"
                        preserve-scroll
                        >{{ item.what }} · {{ item.where }} ·
                        {{ item.results_count }}</Link
                    >
                    <button
                        v-if="
                            canEdit &&
                            !['queued', 'running'].includes(item.status)
                        "
                        type="button"
                        class="pr-2.5 text-muted-foreground hover:text-foreground"
                        :aria-label="`Remove the search for ${item.what} in ${item.where}`"
                        @click="remove(item.id)"
                    >
                        ×
                    </button>
                </div>
            </div>

            <template v-if="selected">
                <WorkingState
                    v-if="['queued', 'running'].includes(selected.status)"
                    :key="selected.id + selected.stage"
                    :icon="UserRoundSearch"
                    :title="
                        selected.stage === 'people'
                            ? 'Finding who runs each business'
                            : `Looking for ${selected.what} in ${selected.where}`
                    "
                    :steps="
                        selected.stage === 'people'
                            ? [
                                  'Reading each business website…',
                                  'Finding owners and managers…',
                                  'Checking who works there today…',
                                  'Still going. This can take a few minutes.',
                              ]
                            : [
                                  'Opening Google Maps…',
                                  'Collecting businesses in the area…',
                                  'Checking who has a website…',
                                  'Still going. Larger searches take a few minutes.',
                              ]
                    "
                    hint="You can leave this page. The results will be waiting under your recent searches."
                />

                <EmptyState
                    v-else-if="selected.status === 'failed'"
                    :icon="AlertCircle"
                    title="The search did not work"
                    :description="
                        selected.error ?? 'Please try again in a moment.'
                    "
                >
                    <Button
                        v-if="canEdit"
                        :disabled="pending"
                        @click="newSearch(selected.criteria)"
                        ><Search /> Change and search again</Button
                    >
                </EmptyState>

                <EmptyState
                    v-else-if="!selected.results.length"
                    :icon="UserRoundSearch"
                    title="No decision makers found"
                    description="Try a bigger city or another kind of business. Small shops often have no one listed."
                >
                    <Button
                        v-if="canEdit"
                        :disabled="pending"
                        @click="newSearch(selected.criteria)"
                        ><Search /> Change and search again</Button
                    >
                </EmptyState>

                <template v-else>
                    <div
                        class="flex flex-wrap items-center justify-between gap-3"
                    >
                        <p class="text-sm text-muted-foreground">
                            {{ selected.results.length }} businesses with
                            decision makers · {{ selected.what }} in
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
                                            aria-label="Select all new businesses"
                                            :checked="allChosen"
                                            @change="toggleAll"
                                        />
                                    </th>
                                    <th class="px-3 py-2.5 font-medium">
                                        Business
                                    </th>
                                    <th class="px-3 py-2.5 font-medium">
                                        Decision makers
                                    </th>
                                    <th class="px-3 py-2.5 font-medium">
                                        Business contact
                                    </th>
                                </tr>
                            </thead>
                            <tbody>
                                <tr
                                    v-for="company in selected.results"
                                    :key="company.place_id"
                                    class="border-b align-top last:border-0"
                                    :class="
                                        existing.has(company.place_id)
                                            ? 'opacity-60'
                                            : 'cursor-pointer hover:bg-muted/40'
                                    "
                                    @click="
                                        canEdit &&
                                        !existing.has(company.place_id) &&
                                        toggle(company.place_id)
                                    "
                                >
                                    <td class="px-3 py-3" @click.stop>
                                        <Check
                                            v-if="
                                                existing.has(company.place_id)
                                            "
                                            class="size-4 text-emerald-500"
                                            aria-label="Already in prospects"
                                        />
                                        <input
                                            v-else-if="canEdit"
                                            type="checkbox"
                                            class="size-4 accent-sky-500"
                                            :aria-label="`Select ${company.name}`"
                                            :checked="
                                                chosen.includes(
                                                    company.place_id,
                                                )
                                            "
                                            @change="toggle(company.place_id)"
                                        />
                                    </td>
                                    <td class="max-w-[16rem] px-3 py-3">
                                        <p class="truncate font-medium">
                                            {{ company.name }}
                                        </p>
                                        <p
                                            class="truncate text-xs text-muted-foreground"
                                        >
                                            {{
                                                [company.type, company.city]
                                                    .filter(Boolean)
                                                    .join(' · ')
                                            }}
                                        </p>
                                    </td>
                                    <td class="px-3 py-3">
                                        <ul class="space-y-1.5">
                                            <li
                                                v-for="person in company.people"
                                                :key="
                                                    person.name + person.title
                                                "
                                                class="text-xs"
                                            >
                                                <span
                                                    class="flex items-center gap-1 text-sm font-medium"
                                                >
                                                    {{ person.name }}
                                                    <a
                                                        v-if="
                                                            person.linkedin_url
                                                        "
                                                        :href="
                                                            person.linkedin_url
                                                        "
                                                        target="_blank"
                                                        rel="noopener"
                                                        class="text-muted-foreground hover:text-foreground"
                                                        :aria-label="`${person.name} on LinkedIn`"
                                                        @click.stop
                                                        ><ExternalLink
                                                            class="size-3.5"
                                                    /></a>
                                                </span>
                                                <span
                                                    class="text-muted-foreground"
                                                    >{{ person.title }}</span
                                                >
                                            </li>
                                        </ul>
                                    </td>
                                    <td class="px-3 py-3 text-xs">
                                        <a
                                            v-if="company.website"
                                            :href="company.website"
                                            target="_blank"
                                            rel="noopener"
                                            class="flex items-center gap-1.5 hover:underline"
                                            @click.stop
                                            ><Globe class="size-3.5" />
                                            Website</a
                                        >
                                        <p
                                            v-if="company.phone"
                                            class="flex items-center gap-1.5"
                                        >
                                            <Phone class="size-3.5" />
                                            {{ company.phone }}
                                        </p>
                                        <p v-if="company.email">
                                            {{ company.email }}
                                        </p>
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>

                    <p class="max-w-3xl text-xs text-muted-foreground">
                        Up to 20 businesses are searched and fewer are shown:
                        only those with a website and a listed owner or manager
                        are kept. We never make up emails or contact details.
                        People are listed from their public profiles, with their
                        title and a link, not an email address. When you add a
                        business, its decision makers go in the notes. Use the
                        email lookup on a prospect to find an address. When you
                        email anyone, say who you are, include a way to opt out
                        and stop when asked, as the law in your country
                        requires.
                    </p>
                </template>
            </template>

            <EmptyState
                v-else
                :icon="UserRoundSearch"
                title="Reach the person who decides"
                description="Pick a kind of business and a city. We bring back businesses with a website and the owners or managers who run them."
            >
                <Button v-if="canEdit" size="lg" @click="newSearch()"
                    ><Search /> Start your first search</Button
                >
            </EmptyState>
        </template>

        <DecisionMakerDialog
            v-model:open="searching"
            :initial="initial"
            :recent-locations="recentLocations"
            :remaining="remaining"
            :available="available"
        />
    </div>
</template>
