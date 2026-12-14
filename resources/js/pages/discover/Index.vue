<script setup lang="ts">
import { Head, Link, router, useForm, usePoll } from '@inertiajs/vue3';
import {
    AlertCircle,
    Check,
    Globe,
    Loader2,
    MapPin,
    Phone,
    Plus,
    Radar as HeaderIcon,
    Search,
    Star,
} from '@lucide/vue';
import { computed, onMounted, ref, watch } from 'vue';
import InputError from '@/components/InputError.vue';
import NativeSelect from '@/components/NativeSelect.vue';
import PageHeader from '@/components/PageHeader.vue';
import { Button } from '@/components/ui/button';
import { timeAgo } from '@/lib/format';
import discoverRoutes from '@/routes/discover';
import prospectRoutes from '@/routes/prospects';
import type { Option } from '@/types';

type Status = 'queued' | 'running' | 'completed' | 'failed';

type Result = {
    place_id: string;
    name: string;
    address: string | null;
    city: string | null;
    country: string | null;
    phone: string | null;
    email: string | null;
    website: string | null;
    maps_url: string | null;
    rating: number | null;
    reviews_count: number | null;
    type: string | null;
};

type SearchSummary = {
    id: string;
    label: string;
    status: Status;
    results_count: number;
    added_count: number;
    user: string | null;
    created_at: string;
};

type SelectedSearch = {
    id: string;
    label: string;
    status: Status;
    error: string | null;
    results: Result[];
    existing: string[];
    completed_at: string | null;
};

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

// Search form
const form = useForm({
    category: props.defaults.category,
    keyword: '',
    location: props.defaults.location,
    min_rating: '',
    min_reviews: '' as string | number,
    website: 'any',
    max_results: '20',
});

const sizeOptions: Option[] = [
    { value: '20', label: '20 businesses' },
    { value: '50', label: '50 businesses' },
    { value: '100', label: '100 businesses' },
];

const ratingOptions: Option[] = [
    { value: '3', label: '3.0 and up' },
    { value: '3.5', label: '3.5 and up' },
    { value: '4', label: '4.0 and up' },
    { value: '4.5', label: '4.5 and up' },
];

const websiteOptions: Option[] = [
    { value: 'any', label: 'With or without' },
    { value: 'with', label: 'Has a website' },
    { value: 'without', label: 'No website' },
];

function search(): void {
    form.transform((data) => ({
        ...data,
        category: data.keyword.trim() ? null : data.category,
        min_rating: data.min_rating || null,
        min_reviews: data.min_reviews === '' ? null : data.min_reviews,
    })).post(discoverRoutes.store.url(), { preserveScroll: true });
}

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
const fresh = computed(() =>
    (props.selected?.results ?? []).filter(
        (result) => !existing.value.has(result.place_id),
    ),
);

watch(
    () => props.selected?.id,
    () => (chosen.value = []),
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
    chosen.value = allChosen.value
        ? []
        : fresh.value.map((result) => result.place_id);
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

const statusLabel: Record<Status, string> = {
    queued: 'Waiting',
    running: 'Searching',
    completed: 'Done',
    failed: 'Failed',
};

const fieldClass =
    'h-9 w-full rounded-md border border-input bg-card px-3 text-sm font-normal shadow-xs outline-none focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50 dark:bg-input/30';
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
            <p v-if="remaining !== null" class="text-sm text-muted-foreground">
                <span class="font-medium text-foreground">{{ remaining }}</span>
                of {{ allowance.limit }} searches left this month
            </p>
        </PageHeader>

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

        <!-- Search -->
        <form
            v-if="canEdit"
            class="@container space-y-4 rounded-xl border bg-card p-4 shadow-xs"
            @submit.prevent="search"
        >
            <div class="grid gap-3 @2xl:grid-cols-[1fr_1fr_1.2fr]">
                <label class="grid gap-1.5 text-sm font-medium">
                    Type of business
                    <NativeSelect
                        v-model="form.category"
                        :options="categories"
                        :disabled="form.keyword.trim() !== ''"
                    />
                </label>
                <label class="grid gap-1.5 text-sm font-medium">
                    Or search for
                    <input
                        v-model="form.keyword"
                        maxlength="120"
                        placeholder="e.g. boutique hotels, gyms"
                        :class="fieldClass"
                    />
                </label>
                <label class="grid gap-1.5 text-sm font-medium">
                    Where
                    <input
                        v-model="form.location"
                        required
                        maxlength="160"
                        placeholder="e.g. Lekki, Lagos"
                        :class="fieldClass"
                    />
                    <InputError :message="form.errors.location" />
                </label>
            </div>
            <div class="flex flex-wrap items-end gap-3">
                <label class="grid gap-1.5 text-sm font-medium">
                    Rating
                    <NativeSelect
                        v-model="form.min_rating"
                        :options="ratingOptions"
                        placeholder="Any rating"
                        class="w-36"
                    />
                </label>
                <label class="grid gap-1.5 text-sm font-medium">
                    At least
                    <span class="flex items-center gap-2">
                        <input
                            v-model="form.min_reviews"
                            type="number"
                            min="0"
                            placeholder="0"
                            class="w-24"
                            :class="fieldClass"
                        />
                        <span class="text-sm font-normal text-muted-foreground"
                            >reviews</span
                        >
                    </span>
                </label>
                <label class="grid gap-1.5 text-sm font-medium">
                    Website
                    <NativeSelect
                        v-model="form.website"
                        :options="websiteOptions"
                        class="w-40"
                    />
                </label>
                <label class="grid gap-1.5 text-sm font-medium">
                    How many
                    <NativeSelect
                        v-model="form.max_results"
                        :options="sizeOptions"
                        class="w-40"
                    />
                </label>
                <Button
                    type="submit"
                    class="ml-auto"
                    :disabled="form.processing || !available || remaining === 0"
                >
                    <Loader2 v-if="form.processing" class="animate-spin" />
                    <Search v-else />
                    Search
                </Button>
            </div>
            <InputError
                :message="form.errors.category || form.errors.min_rating"
            />
            <p v-if="remaining === 0" class="text-sm text-muted-foreground">
                You've used this month's searches. Upgrade your plan for more.
            </p>
        </form>

        <div class="grid gap-5 xl:grid-cols-[16rem_minmax(0,1fr)]">
            <!-- History -->
            <aside class="space-y-2">
                <h2 class="text-sm font-medium text-muted-foreground">
                    Recent searches
                </h2>
                <p
                    v-if="!searches.length"
                    class="text-sm text-muted-foreground"
                >
                    No searches yet.
                </p>
                <button
                    v-for="item in searches"
                    :key="item.id"
                    type="button"
                    class="w-full rounded-lg border px-3 py-2 text-left text-sm transition hover:bg-muted"
                    :class="
                        selected?.id === item.id
                            ? 'border-foreground/30 bg-muted'
                            : 'bg-card'
                    "
                    @click="open(item.id)"
                >
                    <p class="truncate font-medium first-letter:uppercase">
                        {{ item.label }}
                    </p>
                    <p class="text-xs text-muted-foreground">
                        <template v-if="item.status === 'completed'"
                            >{{ item.results_count }} found ·
                            {{ item.added_count }} added</template
                        >
                        <template v-else>{{
                            statusLabel[item.status]
                        }}</template>
                        · {{ timeAgo(item.created_at) }}
                    </p>
                </button>
            </aside>

            <!-- Results -->
            <section class="min-w-0 space-y-3">
                <div
                    v-if="!selected"
                    class="rounded-xl border border-dashed p-12 text-center text-sm text-muted-foreground"
                >
                    <HeaderIcon class="mx-auto mb-2 size-6" />
                    Pick a type of business and a place, then search. Results
                    show up here for you to review.
                </div>

                <template v-else>
                    <div class="flex flex-wrap items-center gap-3">
                        <div class="min-w-0">
                            <h2
                                class="truncate font-medium first-letter:uppercase"
                            >
                                {{ selected.label }}
                            </h2>
                            <p
                                v-if="selected.status === 'completed'"
                                class="text-xs text-muted-foreground"
                            >
                                {{ selected.results.length }} businesses ·
                                {{ existing.size }} already in your prospects
                            </p>
                        </div>
                        <Button
                            v-if="canEdit && selected.status === 'completed'"
                            class="ml-auto"
                            :disabled="!chosen.length || adding"
                            @click="add"
                        >
                            <Loader2 v-if="adding" class="animate-spin" />
                            <Plus v-else />
                            Add {{ chosen.length || '' }} to prospects
                        </Button>
                    </div>

                    <div
                        v-if="['queued', 'running'].includes(selected.status)"
                        class="space-y-2"
                    >
                        <p
                            class="flex items-center gap-2 text-sm text-muted-foreground"
                        >
                            <Loader2 class="size-4 animate-spin" /> Searching
                            Google Maps… this can take a minute.
                        </p>
                        <div
                            v-for="n in 5"
                            :key="n"
                            class="h-14 animate-pulse rounded-lg bg-muted"
                        />
                    </div>

                    <p
                        v-else-if="selected.status === 'failed'"
                        class="flex items-center gap-2 rounded-lg border border-destructive/30 bg-destructive/5 p-3 text-sm"
                    >
                        <AlertCircle class="size-4 text-destructive" />
                        {{ selected.error }}
                    </p>

                    <p
                        v-else-if="!selected.results.length"
                        class="rounded-xl border border-dashed p-10 text-center text-sm text-muted-foreground"
                    >
                        Nothing matched. Try a wider area or fewer filters.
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
                                    <th class="px-3 py-2.5 font-medium">
                                        Rating
                                    </th>
                                    <th class="px-3 py-2.5 font-medium">
                                        Website
                                    </th>
                                    <th class="px-3 py-2.5 font-medium">
                                        Contact
                                    </th>
                                </tr>
                            </thead>
                            <tbody>
                                <tr
                                    v-for="result in selected.results"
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
                                                v-if="
                                                    result.type && result.city
                                                "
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
                                        <span
                                            v-else
                                            class="text-muted-foreground"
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

                    <p
                        v-if="selected.status === 'completed' && existing.size"
                        class="text-xs text-muted-foreground"
                    >
                        Ticked businesses are already
                        <Link
                            :href="prospectRoutes.index()"
                            class="underline hover:text-foreground"
                            >in your prospects</Link
                        >.
                    </p>
                </template>
            </section>
        </div>
    </div>
</template>
