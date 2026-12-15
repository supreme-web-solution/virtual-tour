<script setup lang="ts">
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import {
    Columns3,
    Download,
    Eye,
    Loader2,
    Plus,
    Radar,
    Search,
    Star,
    Target as HeaderIcon,
    Trash2,
    Upload,
    X,
} from '@lucide/vue';
import { computed, ref, watch } from 'vue';
import ProspectFields from '@/components/crm/ProspectFields.vue';
import type { ProspectFieldValues } from '@/components/crm/ProspectFields.vue';
import ProspectingSteps from '@/components/crm/ProspectingSteps.vue';
import EmptyState from '@/components/EmptyState.vue';
import InputError from '@/components/InputError.vue';
import NativeSelect from '@/components/NativeSelect.vue';
import PageHeader from '@/components/PageHeader.vue';
import PaginationLinks from '@/components/PaginationLinks.vue';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import {
    Sheet,
    SheetContent,
    SheetDescription,
    SheetHeader,
    SheetTitle,
} from '@/components/ui/sheet';
import { formatMoney } from '@/lib/format';
import discoverRoutes from '@/routes/discover';
import pipelineRoutes from '@/routes/pipeline';
import prospectRoutes from '@/routes/prospects';
import type { Option, Paginated } from '@/types';

type Prospect = {
    id: string;
    name: string;
    category: string | null;
    contact_name: string | null;
    email: string | null;
    phone: string | null;
    website: string | null;
    address: string | null;
    city: string | null;
    country: string | null;
    maps_url: string | null;
    rating: number | null;
    reviews_count: number | null;
    tour_status: 'unknown' | 'has_tour' | 'no_tour';
    stage: string;
    deal_value: number | null;
    source: string;
    retrieved_at: string | null;
    notes: string | null;
    assigned_to: string;
    assignee: string | null;
    client: { id: string; name: string } | null;
    created_at: string;
};

type Filters = {
    search: string;
    stage: string;
    category: string;
    tour_status: string;
    assigned: string;
    sort: string;
};

const props = defineProps<{
    prospects: Paginated<Prospect>;
    filters: Filters;
    stageCounts: Record<string, number>;
    total: number;
    options: {
        stages: Option[];
        categories: Option[];
        tourStatuses: Option[];
        members: Option[];
    };
    currency: string;
    canEdit: boolean;
    importLimit: number;
}>();

// Filters
const filters = ref<Filters>({ ...props.filters });
let searchTimer: ReturnType<typeof setTimeout> | undefined;

function load(): void {
    const query = Object.fromEntries(
        Object.entries(filters.value).filter(
            ([key, value]) =>
                value !== '' && !(key === 'sort' && value === 'latest'),
        ),
    );

    router.get(prospectRoutes.index.url(), query, {
        preserveState: true,
        preserveScroll: true,
        replace: true,
        only: ['prospects', 'filters'],
    });
}

watch(
    () => filters.value.search,
    () => {
        clearTimeout(searchTimer);
        searchTimer = setTimeout(load, 300);
    },
);
watch(
    () => [
        filters.value.stage,
        filters.value.category,
        filters.value.tour_status,
        filters.value.assigned,
        filters.value.sort,
    ],
    load,
);

const hasFilters = computed(() =>
    ['search', 'category', 'tour_status', 'assigned'].some(
        (key) => filters.value[key as keyof Filters] !== '',
    ),
);

function clearFilters(): void {
    filters.value = {
        ...filters.value,
        search: '',
        category: '',
        tour_status: '',
        assigned: '',
    };
}

const assignedOptions = computed<Option[]>(() => [
    { value: 'me', label: 'Assigned to me' },
    { value: 'none', label: 'Unassigned' },
    ...props.options.members,
]);

const labelOf = (list: Option[], value: string | null): string =>
    list.find((option) => option.value === value)?.label ?? '';

const stageTone: Record<string, string> = {
    new: 'bg-slate-500/10 text-slate-700 dark:text-slate-300',
    contacted: 'bg-sky-500/10 text-sky-700 dark:text-sky-300',
    responded: 'bg-indigo-500/10 text-indigo-700 dark:text-indigo-300',
    qualified: 'bg-violet-500/10 text-violet-700 dark:text-violet-300',
    proposal_sent: 'bg-amber-500/10 text-amber-700 dark:text-amber-300',
    negotiation: 'bg-orange-500/10 text-orange-700 dark:text-orange-300',
    won: 'bg-emerald-500/10 text-emerald-700 dark:text-emerald-300',
    lost: 'bg-rose-500/10 text-rose-700 dark:text-rose-300',
};

const tourTone: Record<Prospect['tour_status'], string> = {
    unknown: 'text-muted-foreground',
    has_tour: 'text-amber-600 dark:text-amber-400',
    no_tour: 'text-emerald-600 dark:text-emerald-400',
};

// Selection and bulk actions
const selected = ref<string[]>([]);
const allSelected = computed(
    () =>
        props.prospects.data.length > 0 &&
        props.prospects.data.every((item) => selected.value.includes(item.id)),
);

watch(
    () => props.prospects.data,
    () => {
        const visible = props.prospects.data.map((item) => item.id);
        selected.value = selected.value.filter((id) => visible.includes(id));
    },
);

function toggleAll(): void {
    selected.value = allSelected.value
        ? []
        : props.prospects.data.map((item) => item.id);
}

function toggle(id: string): void {
    selected.value = selected.value.includes(id)
        ? selected.value.filter((item) => item !== id)
        : [...selected.value, id];
}

const bulkStage = ref('');
const bulkAssignee = ref('');
const confirmDelete = ref(false);
/** Set when deleting from a row; otherwise the ticked ones are deleted. */
const deleting = ref<Prospect | null>(null);

function askDelete(item: Prospect | null = null): void {
    deleting.value = item;
    confirmDelete.value = true;
}
const bulkBusy = ref(false);

function bulk(
    action: 'stage' | 'assign' | 'delete',
    extra: Record<string, unknown> = {},
    ids: string[] = selected.value,
): void {
    bulkBusy.value = true;
    router.post(
        prospectRoutes.bulk.url(),
        { ids, action, ...extra },
        {
            preserveScroll: true,
            onSuccess: () => {
                if (ids === selected.value) {
                    selected.value = [];
                }

                confirmDelete.value = false;
            },
            onFinish: () => (bulkBusy.value = false),
        },
    );
}

watch(bulkStage, (stage) => {
    if (stage) {
        bulk('stage', { stage });
        bulkStage.value = '';
    }
});

watch(bulkAssignee, (value) => {
    if (value) {
        bulk('assign', { assigned_to: value === 'none' ? null : value });
        bulkAssignee.value = '';
    }
});

function setStage(item: Prospect, stage: string): void {
    bulk('stage', { stage }, [item.id]);
}

// Detail / create sheet
const fieldClass =
    'h-9 w-full rounded-md border border-input bg-card px-3 text-sm shadow-xs outline-none focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50 dark:bg-input/30';

const sheetOpen = ref(false);

const form = useForm<ProspectFieldValues>({
    name: '',
    category: '',
    contact_name: '',
    email: '',
    phone: '',
    website: '',
    address: '',
    city: '',
    country: '',
    maps_url: '',
    rating: '',
    reviews_count: '',
    tour_status: 'unknown',
    stage: 'new',
    deal_value: '',
    notes: '',
    assigned_to: '',
});

function openNew(): void {
    form.reset();
    form.clearErrors();
    sheetOpen.value = true;
}

function save(): void {
    form.post(prospectRoutes.store.url());
}

function openProspect(item: Prospect): void {
    router.visit(prospectRoutes.show.url(item.id));
}

// Import
const importOpen = ref(false);
const importForm = useForm<{ file: File | null }>({ file: null });

function pickFile(event: Event): void {
    importForm.file = (event.target as HTMLInputElement).files?.[0] ?? null;
}

function runImport(): void {
    importForm.post(prospectRoutes.import.url(), {
        forceFormData: true,
        preserveScroll: true,
        onSuccess: () => {
            importOpen.value = false;
            importForm.reset();
        },
    });
}

const exportUrl = computed(() =>
    prospectRoutes.export.url({
        query: Object.fromEntries(
            Object.entries(filters.value).filter(([, value]) => value !== ''),
        ),
    }),
);
</script>

<template>
    <Head title="Prospects" />

    <div class="flex flex-col gap-5 p-4 sm:p-6">
        <PageHeader
            title="Prospects"
            :icon="HeaderIcon"
            tone="violet"
            description="Businesses you want to sell virtual tours to. Track where each one stands and who is working on it."
        >
            <div class="flex flex-wrap gap-2">
                <Button
                    v-if="canEdit"
                    variant="outline"
                    @click="importOpen = true"
                    ><Upload /> Import CSV</Button
                >
                <Button v-if="total" variant="outline" as-child>
                    <Link :href="pipelineRoutes.index()"
                        ><Columns3 /> Board</Link
                    >
                </Button>
                <Button v-if="total" variant="outline" as-child>
                    <a :href="exportUrl"><Download /> Export</a>
                </Button>
                <Button v-if="canEdit" variant="outline" @click="openNew"
                    ><Plus /> Add prospect</Button
                >
                <Button as-child>
                    <Link :href="discoverRoutes.index()"
                        ><Radar /> Find businesses</Link
                    >
                </Button>
            </div>
        </PageHeader>

        <ProspectingSteps current="prospects" />

        <EmptyState
            v-if="!total"
            :icon="HeaderIcon"
            title="Build your prospect list"
            description="Search for businesses near you, or add the ones you already know by hand or from a spreadsheet."
        >
            <div v-if="canEdit" class="flex flex-wrap justify-center gap-2">
                <Button as-child>
                    <Link :href="discoverRoutes.index()"
                        ><Radar /> Find businesses</Link
                    >
                </Button>
                <Button variant="outline" @click="openNew"
                    ><Plus /> Add a prospect</Button
                >
                <Button variant="outline" @click="importOpen = true"
                    ><Upload /> Import CSV</Button
                >
            </div>
        </EmptyState>

        <template v-else>
            <!-- Pipeline stages -->
            <div class="flex gap-1.5 overflow-x-auto pb-1">
                <button
                    type="button"
                    class="shrink-0 rounded-full border px-3 py-1.5 text-sm transition"
                    :class="
                        filters.stage === ''
                            ? 'border-foreground bg-foreground text-background'
                            : 'hover:bg-muted'
                    "
                    @click="filters.stage = ''"
                >
                    All <span class="opacity-60">{{ total }}</span>
                </button>
                <button
                    v-for="stage in options.stages"
                    :key="stage.value"
                    type="button"
                    class="shrink-0 rounded-full border px-3 py-1.5 text-sm transition"
                    :class="
                        filters.stage === stage.value
                            ? 'border-foreground bg-foreground text-background'
                            : 'hover:bg-muted'
                    "
                    @click="filters.stage = stage.value"
                >
                    {{ stage.label }}
                    <span class="opacity-60">{{
                        stageCounts[stage.value] ?? 0
                    }}</span>
                </button>
            </div>

            <!-- Filters -->
            <div class="flex flex-wrap items-center gap-2">
                <label class="relative min-w-[14rem] flex-1">
                    <span class="sr-only">Search prospects</span>
                    <Search
                        class="pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2 text-muted-foreground"
                    />
                    <input
                        v-model="filters.search"
                        type="search"
                        placeholder="Search name, contact, email, phone or city…"
                        :class="fieldClass"
                        class="pl-9"
                    />
                </label>
                <NativeSelect
                    v-model="filters.category"
                    :options="options.categories"
                    placeholder="All categories"
                    class="w-44"
                />
                <NativeSelect
                    v-model="filters.tour_status"
                    :options="options.tourStatuses"
                    placeholder="Any tour status"
                    class="w-44"
                />
                <NativeSelect
                    v-model="filters.assigned"
                    :options="assignedOptions"
                    placeholder="Anyone"
                    class="w-40"
                />
                <NativeSelect
                    v-model="filters.sort"
                    :options="[
                        { value: 'latest', label: 'Newest first' },
                        { value: 'name', label: 'Name A–Z' },
                        { value: 'rating', label: 'Best rated' },
                        { value: 'value', label: 'Highest value' },
                    ]"
                    class="w-36"
                />
                <Button
                    v-if="hasFilters"
                    variant="ghost"
                    size="sm"
                    @click="clearFilters"
                    ><X /> Clear</Button
                >
            </div>

            <!-- Bulk actions -->
            <div
                v-if="selected.length && canEdit"
                class="flex flex-wrap items-center gap-2 rounded-lg border bg-muted/50 px-3 py-2 text-sm"
            >
                <span class="font-medium">{{ selected.length }} selected</span>
                <NativeSelect
                    v-model="bulkStage"
                    :options="options.stages"
                    placeholder="Move to stage…"
                    class="w-44"
                    :disabled="bulkBusy"
                />
                <NativeSelect
                    v-model="bulkAssignee"
                    :options="[
                        { value: 'none', label: 'Nobody' },
                        ...options.members,
                    ]"
                    placeholder="Assign to…"
                    class="w-40"
                    :disabled="bulkBusy"
                />
                <Button
                    variant="ghost"
                    size="sm"
                    class="text-destructive"
                    :disabled="bulkBusy"
                    @click="askDelete()"
                    ><Trash2 /> Delete</Button
                >
                <Button
                    variant="ghost"
                    size="sm"
                    class="ml-auto"
                    @click="selected = []"
                    >Clear selection</Button
                >
            </div>

            <!-- Table -->
            <div class="overflow-x-auto rounded-xl border bg-card shadow-xs">
                <table class="w-full min-w-[56rem] text-sm">
                    <thead
                        class="border-b bg-muted/40 text-left text-xs text-muted-foreground"
                    >
                        <tr>
                            <th class="w-10 px-3 py-2.5">
                                <input
                                    v-if="canEdit"
                                    type="checkbox"
                                    class="size-4 accent-sky-500"
                                    aria-label="Select all on this page"
                                    :checked="allSelected"
                                    @change="toggleAll"
                                />
                            </th>
                            <th class="px-3 py-2.5 font-medium">Business</th>
                            <th class="px-3 py-2.5 font-medium">Contact</th>
                            <th class="px-3 py-2.5 font-medium">Rating</th>
                            <th class="px-3 py-2.5 font-medium">
                                Virtual tour
                            </th>
                            <th class="px-3 py-2.5 font-medium">Stage</th>
                            <th class="px-3 py-2.5 font-medium">Owner</th>
                            <th class="px-3 py-2.5 text-right font-medium">
                                Value
                            </th>
                            <th class="px-3 py-2.5 text-right font-medium">
                                Actions
                            </th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr
                            v-for="item in prospects.data"
                            :key="item.id"
                            class="cursor-pointer border-b transition last:border-0 hover:bg-muted/40"
                            :class="
                                selected.includes(item.id) ? 'bg-sky-500/5' : ''
                            "
                            @click="openProspect(item)"
                        >
                            <td class="px-3 py-2.5" @click.stop>
                                <input
                                    v-if="canEdit"
                                    type="checkbox"
                                    class="size-4 accent-sky-500"
                                    :aria-label="`Select ${item.name}`"
                                    :checked="selected.includes(item.id)"
                                    @change="toggle(item.id)"
                                />
                            </td>
                            <td class="max-w-[16rem] px-3 py-2.5">
                                <Link
                                    :href="prospectRoutes.show(item.id)"
                                    class="block truncate font-medium hover:text-sky-600 hover:underline dark:hover:text-sky-400"
                                    :title="`View ${item.name}`"
                                    @click.stop
                                >
                                    {{ item.name }}
                                </Link>
                                <p
                                    class="truncate text-xs text-muted-foreground"
                                >
                                    {{
                                        [
                                            labelOf(
                                                options.categories,
                                                item.category,
                                            ),
                                            item.city,
                                        ]
                                            .filter(Boolean)
                                            .join(' · ') || '—'
                                    }}
                                </p>
                            </td>
                            <td class="max-w-[14rem] px-3 py-2.5">
                                <p class="truncate">
                                    {{
                                        item.contact_name ||
                                        item.email ||
                                        item.phone ||
                                        '—'
                                    }}
                                </p>
                                <p
                                    v-if="item.contact_name"
                                    class="truncate text-xs text-muted-foreground"
                                >
                                    {{ item.email || item.phone }}
                                </p>
                            </td>
                            <td class="px-3 py-2.5 whitespace-nowrap">
                                <span
                                    v-if="item.rating !== null"
                                    class="inline-flex items-center gap-1"
                                    ><Star
                                        class="size-3.5 fill-amber-400 text-amber-400"
                                    />{{ item.rating.toFixed(1) }}
                                    <span
                                        v-if="item.reviews_count"
                                        class="text-xs text-muted-foreground"
                                        >({{ item.reviews_count }})</span
                                    ></span
                                >
                                <span v-else class="text-muted-foreground"
                                    >—</span
                                >
                            </td>
                            <td
                                class="px-3 py-2.5 text-xs whitespace-nowrap"
                                :class="tourTone[item.tour_status]"
                            >
                                {{
                                    labelOf(
                                        options.tourStatuses,
                                        item.tour_status,
                                    )
                                }}
                            </td>
                            <td class="px-3 py-2.5" @click.stop>
                                <NativeSelect
                                    :model-value="item.stage"
                                    :options="options.stages"
                                    :disabled="!canEdit"
                                    class="w-36"
                                    :trigger-class="[
                                        'cursor-pointer rounded-full border-transparent px-3 text-xs font-medium shadow-none data-[size=default]:h-7 dark:border-transparent dark:bg-current/10 dark:hover:bg-current/20',
                                        stageTone[item.stage],
                                    ]"
                                    :aria-label="`Stage of ${item.name}`"
                                    @update:model-value="
                                        (value) =>
                                            value && setStage(item, value)
                                    "
                                />
                            </td>
                            <td
                                class="max-w-[9rem] truncate px-3 py-2.5 text-muted-foreground"
                            >
                                {{ item.assignee ?? '—' }}
                            </td>
                            <td
                                class="px-3 py-2.5 text-right whitespace-nowrap"
                            >
                                {{
                                    item.deal_value !== null
                                        ? formatMoney(
                                              Math.round(item.deal_value * 100),
                                              currency,
                                          )
                                        : '—'
                                }}
                            </td>
                            <td
                                class="cursor-default px-3 py-2.5 text-right whitespace-nowrap"
                                @click.stop
                            >
                                <Button
                                    variant="ghost"
                                    size="icon-sm"
                                    as-child
                                    title="View details"
                                >
                                    <Link
                                        :href="prospectRoutes.show(item.id)"
                                        :aria-label="`View ${item.name}`"
                                        ><Eye
                                    /></Link>
                                </Button>
                                <Button
                                    v-if="canEdit"
                                    variant="ghost"
                                    size="icon-sm"
                                    class="text-muted-foreground hover:bg-destructive/10 hover:text-destructive"
                                    title="Delete"
                                    :aria-label="`Delete ${item.name}`"
                                    @click="askDelete(item)"
                                    ><Trash2
                                /></Button>
                            </td>
                        </tr>
                        <tr v-if="!prospects.data.length">
                            <td
                                colspan="9"
                                class="px-3 py-12 text-center text-muted-foreground"
                            >
                                No prospects match these filters.
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>

            <PaginationLinks
                v-if="prospects.last_page > 1"
                :paginator="prospects"
            />
        </template>

        <!-- New prospect -->
        <Sheet v-model:open="sheetOpen">
            <SheetContent class="w-full overflow-y-auto sm:max-w-xl">
                <SheetHeader>
                    <SheetTitle>New prospect</SheetTitle>
                    <SheetDescription
                        >A business you'd like to win.</SheetDescription
                    >
                </SheetHeader>
                <form class="space-y-5 px-4 pb-6" @submit.prevent="save">
                    <ProspectFields
                        :form="form"
                        :options="options"
                        :currency="currency"
                        with-stage
                    />
                    <Button type="submit" :disabled="form.processing">
                        <Loader2 v-if="form.processing" class="animate-spin" />
                        Add prospect
                    </Button>
                </form>
            </SheetContent>
        </Sheet>

        <!-- Import -->
        <Dialog v-model:open="importOpen">
            <DialogContent class="sm:max-w-md">
                <DialogHeader>
                    <DialogTitle>Import prospects from CSV</DialogTitle>
                    <DialogDescription>
                        Use a spreadsheet saved as CSV with a header row. We
                        recognise columns like Name, Contact, Email, Phone,
                        Website, Address, City, Country, Category, Rating and
                        Reviews. Up to {{ importLimit }} rows; businesses
                        already in your list are skipped.
                    </DialogDescription>
                </DialogHeader>
                <form class="grid gap-3" @submit.prevent="runImport">
                    <input
                        type="file"
                        accept=".csv,text/csv"
                        class="text-sm file:mr-3 file:rounded-md file:border file:bg-muted file:px-3 file:py-1.5 file:text-sm"
                        @change="pickFile"
                    />
                    <InputError :message="importForm.errors.file" />
                    <DialogFooter>
                        <Button
                            type="button"
                            variant="ghost"
                            @click="importOpen = false"
                            >Cancel</Button
                        >
                        <Button
                            type="submit"
                            :disabled="
                                !importForm.file || importForm.processing
                            "
                        >
                            <Loader2
                                v-if="importForm.processing"
                                class="animate-spin"
                            />
                            <Upload v-else /> Import
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>

        <!-- Bulk delete -->
        <Dialog v-model:open="confirmDelete">
            <DialogContent class="sm:max-w-sm">
                <DialogHeader>
                    <DialogTitle>{{
                        deleting
                            ? `Delete ${deleting.name}?`
                            : selected.length === 1
                              ? 'Delete 1 prospect?'
                              : `Delete ${selected.length} prospects?`
                    }}</DialogTitle>
                    <DialogDescription
                        >Their details and notes are removed. Clients made from
                        them are kept. This can't be undone.</DialogDescription
                    >
                </DialogHeader>
                <DialogFooter>
                    <Button variant="ghost" @click="confirmDelete = false"
                        >Cancel</Button
                    >
                    <Button
                        variant="destructive"
                        :disabled="bulkBusy"
                        @click="
                            bulk(
                                'delete',
                                {},
                                deleting ? [deleting.id] : selected,
                            )
                        "
                        >Delete</Button
                    >
                </DialogFooter>
            </DialogContent>
        </Dialog>
    </div>
</template>
