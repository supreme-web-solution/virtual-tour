<script setup lang="ts">
import { useForm } from '@inertiajs/vue3';
import { Loader2, Search, SlidersHorizontal } from '@lucide/vue';
import { computed, ref, watch } from 'vue';
import InputError from '@/components/InputError.vue';
import NativeSelect from '@/components/NativeSelect.vue';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import discoverRoutes from '@/routes/discover';
import BusinessTypePicker from './BusinessTypePicker.vue';
import { BUSINESS_TYPES } from './businessTypes';
import LocationPicker from './LocationPicker.vue';
import type { SearchCriteria } from './types';

const props = defineProps<{
    /** What the form starts with each time it opens. */
    initial: SearchCriteria;
    recentLocations: string[];
    remaining: number | null;
    available: boolean;
}>();

const open = defineModel<boolean>('open', { required: true });

const what = ref<string[]>([]);
const showFilters = ref(false);
const form = useForm({
    location: '',
    min_rating: '',
    min_reviews: '' as string | number,
    website: 'any',
    max_results: '20',
    radius_miles: '10',
    near: '',
});
const byDistance = ref(false);

watch(
    open,
    (isOpen) => {
        if (!isOpen) {
            return;
        }

        const initial = props.initial;

        what.value = [...initial.terms];
        form.clearErrors();
        form.location = initial.location;
        form.min_rating = initial.min_rating?.toString() ?? '';
        form.min_reviews = initial.min_reviews ?? '';
        form.website = initial.website;
        form.max_results = String(initial.max_results);
        byDistance.value = Boolean(initial.radius_miles);
        form.radius_miles = String(initial.radius_miles ?? 10);
        form.near = initial.near;
        showFilters.value = Boolean(
            initial.min_rating ||
            initial.min_reviews ||
            initial.website !== 'any',
        );
    },
    { immediate: true },
);

const sizeOptions = [
    { value: '20', label: '20 businesses' },
    { value: '50', label: '50 businesses' },
    { value: '100', label: '100 businesses' },
];
const ratingOptions = [
    { value: '3', label: '3.0 and up' },
    { value: '3.5', label: '3.5 and up' },
    { value: '4', label: '4.0 and up' },
    { value: '4.5', label: '4.5 and up' },
];
const websiteOptions = [
    { value: 'any', label: 'With or without' },
    { value: 'with', label: 'Has a website' },
    { value: 'without', label: 'No website' },
];

const searchModes = [
    { value: false, label: 'Whole area' },
    { value: true, label: 'By distance' },
];
const radiusOptions = [1, 3, 5, 10, 25, 50].map((miles) => ({
    value: String(miles),
    label: miles === 1 ? '1 mile' : `${miles} miles`,
}));

const ready = computed(
    () => what.value.length > 0 && form.location.trim().length >= 2,
);
const typeErrors = computed(() =>
    Object.fromEntries(
        Object.entries(form.errors as Record<string, string>).filter(([key]) =>
            /^(category|keyword|terms)/.test(key),
        ),
    ),
);
const outOfSearches = computed(() => props.remaining === 0);

function submit(): void {
    if (!ready.value) {
        return;
    }

    form.transform((data) => ({
        ...data,
        terms: what.value.map((keyword) => ({
            keyword,
            category:
                BUSINESS_TYPES.find((type) => type.query === keyword)?.market ??
                null,
        })),
        min_rating: data.min_rating || null,
        min_reviews: data.min_reviews === '' ? null : data.min_reviews,
        radius_miles: byDistance.value ? data.radius_miles : null,
        near: byDistance.value ? data.near.trim() || null : null,
    })).post(discoverRoutes.store.url(), {
        preserveScroll: true,
        onSuccess: () => (open.value = false),
    });
}
</script>

<template>
    <Dialog v-model:open="open">
        <DialogContent
            class="flex max-h-[92vh] flex-col gap-0 p-0 sm:max-w-2xl"
        >
            <DialogHeader class="border-b p-5">
                <DialogTitle>Find businesses</DialogTitle>
                <DialogDescription
                    >Choose who you want to reach and where. We search Google
                    Maps for you.</DialogDescription
                >
            </DialogHeader>

            <form class="flex min-h-0 flex-col" @submit.prevent="submit">
                <div class="space-y-6 overflow-y-auto p-5">
                    <section class="space-y-2">
                        <h3 class="text-sm font-semibold">
                            1. What kind of business?
                        </h3>
                        <BusinessTypePicker v-model="what" />
                        <InputError :message="Object.values(typeErrors)[0]" />
                    </section>

                    <section class="space-y-2">
                        <h3 class="text-sm font-semibold">2. Where?</h3>
                        <div
                            class="inline-flex rounded-lg border bg-muted/40 p-0.5 text-sm"
                            role="group"
                            aria-label="How to search"
                        >
                            <button
                                v-for="mode in searchModes"
                                :key="mode.label"
                                type="button"
                                class="rounded-md px-3 py-1 transition-colors"
                                :class="
                                    byDistance === mode.value
                                        ? 'bg-card font-medium shadow-xs'
                                        : 'text-muted-foreground hover:text-foreground'
                                "
                                :aria-pressed="byDistance === mode.value"
                                @click="byDistance = mode.value"
                            >
                                {{ mode.label }}
                            </button>
                        </div>
                        <LocationPicker
                            v-model="form.location"
                            :recent="recentLocations"
                            :hide-area="byDistance"
                        />
                        <InputError :message="form.errors.location" />
                        <div
                            v-if="byDistance"
                            class="grid gap-3 sm:grid-cols-[10rem_1fr]"
                        >
                            <div class="grid gap-1.5 text-sm font-medium">
                                Within
                                <NativeSelect
                                    v-model="form.radius_miles"
                                    :options="radiusOptions"
                                    aria-label="Distance"
                                />
                            </div>
                            <label class="grid gap-1.5 text-sm font-medium">
                                Of this point
                                <input
                                    v-model="form.near"
                                    maxlength="160"
                                    placeholder="Address or ZIP, or leave empty for the city center"
                                    class="h-9 w-full rounded-lg border border-input bg-card px-3 text-sm font-normal shadow-xs outline-none focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50"
                                />
                            </label>
                            <p
                                class="text-xs text-muted-foreground sm:col-span-2"
                            >
                                Keeps only businesses this close in a straight
                                line, nearest first, so you may get fewer than
                                you asked for.
                            </p>
                        </div>
                        <InputError
                            :message="
                                form.errors.near || form.errors.radius_miles
                            "
                        />
                    </section>

                    <section class="space-y-3">
                        <button
                            type="button"
                            class="flex items-center gap-2 text-sm font-medium text-muted-foreground hover:text-foreground"
                            :aria-expanded="showFilters"
                            @click="showFilters = !showFilters"
                        >
                            <SlidersHorizontal class="size-4" />
                            {{ showFilters ? 'Hide filters' : 'More filters' }}
                        </button>
                        <div
                            v-if="showFilters"
                            class="grid gap-3 sm:grid-cols-2"
                        >
                            <div class="grid gap-1.5 text-sm font-medium">
                                Rating
                                <NativeSelect
                                    v-model="form.min_rating"
                                    :options="ratingOptions"
                                    placeholder="Any rating"
                                    aria-label="Rating"
                                />
                            </div>
                            <label class="grid gap-1.5 text-sm font-medium">
                                At least this many reviews
                                <input
                                    v-model="form.min_reviews"
                                    type="number"
                                    min="0"
                                    placeholder="0"
                                    class="h-9 w-full rounded-lg border border-input bg-card px-3 text-sm font-normal shadow-xs outline-none focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50"
                                />
                            </label>
                            <div class="grid gap-1.5 text-sm font-medium">
                                Website
                                <NativeSelect
                                    v-model="form.website"
                                    :options="websiteOptions"
                                    aria-label="Website"
                                />
                            </div>
                            <div class="grid gap-1.5 text-sm font-medium">
                                How many in total
                                <NativeSelect
                                    v-model="form.max_results"
                                    :options="sizeOptions"
                                    aria-label="How many"
                                />
                            </div>
                        </div>
                        <InputError
                            :message="
                                form.errors.min_rating ||
                                form.errors.min_reviews
                            "
                        />
                    </section>
                </div>

                <div
                    class="flex flex-wrap items-center justify-between gap-3 border-t p-4"
                >
                    <p class="text-xs text-muted-foreground">
                        <template v-if="outOfSearches"
                            >You have used this month's searches. Upgrade your
                            plan for more.</template
                        >
                        <template v-else-if="remaining !== null"
                            >Uses 1 of your {{ remaining }} remaining
                            searches</template
                        >
                    </p>
                    <Button
                        type="submit"
                        class="ml-auto"
                        :disabled="
                            !ready ||
                            form.processing ||
                            !available ||
                            outOfSearches
                        "
                    >
                        <Loader2 v-if="form.processing" class="animate-spin" />
                        <Search v-else />
                        {{ form.processing ? 'Starting…' : 'Search' }}
                    </Button>
                </div>
            </form>
        </DialogContent>
    </Dialog>
</template>
