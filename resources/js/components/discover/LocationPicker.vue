<script setup lang="ts">
import { MapPin } from '@lucide/vue';
import { computed, reactive, watch } from 'vue';
import NativeSelect from '@/components/NativeSelect.vue';
import {
    citiesFor,
    countryOptions,
    findCountry,
    formatPlace,
    hasRegions,
    parsePlace,
} from './places';

const props = defineProps<{
    /** Places searched before, offered as one-tap choices. */
    recent: string[];
    /** A distance search has its own centre point instead of a neighborhood. */
    hideArea?: boolean;
    /** Only American places are offered, so no country is asked for. */
    usOnly?: boolean;
}>();

const location = defineModel<string>({ required: true });

const place = reactive(parsePlace(location.value));
// What is shown below is exactly what will be searched, state included.
if (place.city) {
    location.value = formatPlace(place);
}

watch(place, () => (location.value = formatPlace(place)));
watch(
    () => props.hideArea,
    (hidden) => hidden && (place.area = ''),
    { immediate: true },
);
watch(location, (value) => {
    if (value && value !== formatPlace(place)) {
        Object.assign(place, parsePlace(value));
    }
});

const country = computed(() => findCountry(place.country));
const countries = computed(() => countryOptions(place.country));
const regionOptions = computed(() =>
    Object.keys(country.value.regions).map((name) => ({
        value: name,
        label: name,
    })),
);
const needsRegion = computed(() => hasRegions(country.value));
const cities = computed(() => citiesFor(country.value, place.region));
const suggestions = computed(() => {
    const term = place.city.trim().toLowerCase();

    if (cities.value.some((city) => city.toLowerCase() === term)) {
        return cities.value;
    }

    return cities.value.filter((city) => city.toLowerCase().includes(term));
});

function changeCountry(value: string | null): void {
    Object.assign(place, {
        country: value ?? 'United States',
        region: '',
        city: '',
        area: '',
    });
    location.value = formatPlace(place);
}

function changeRegion(value: string | null): void {
    Object.assign(place, { region: value ?? '', city: '', area: '' });
    location.value = formatPlace(place);
}

function useRecent(value: string): void {
    Object.assign(place, parsePlace(value));
    location.value = value;
}

const field =
    'h-9 w-full rounded-lg border border-input bg-card px-3 text-sm font-normal shadow-xs outline-none focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50';
</script>

<template>
    <div class="space-y-3">
        <div
            v-if="props.recent.length"
            class="flex flex-wrap items-center gap-1.5 text-xs"
        >
            <span class="text-muted-foreground">Used before:</span>
            <button
                v-for="item in props.recent"
                :key="item"
                type="button"
                class="rounded-full border bg-card px-2.5 py-1 hover:border-foreground/30 hover:bg-muted"
                @click="useRecent(item)"
            >
                {{ item }}
            </button>
        </div>

        <div class="grid gap-3 sm:grid-cols-2">
            <div v-if="!usOnly" class="grid gap-1.5 text-sm font-medium">
                Country
                <NativeSelect
                    :model-value="place.country"
                    :options="countries"
                    searchable
                    aria-label="Country"
                    @update:model-value="changeCountry"
                />
            </div>
            <div v-if="needsRegion" class="grid gap-1.5 text-sm font-medium">
                {{ country.regionLabel }}
                <NativeSelect
                    :model-value="place.region"
                    :options="regionOptions"
                    :placeholder="`Choose a ${country.regionLabel.toLowerCase()}`"
                    :aria-label="country.regionLabel"
                    @update:model-value="changeRegion"
                />
            </div>
        </div>

        <div
            v-if="!needsRegion || place.region"
            class="space-y-2 text-sm font-medium"
        >
            <label class="grid gap-1.5">
                City or town
                <input
                    v-model="place.city"
                    maxlength="60"
                    :placeholder="
                        suggestions.length
                            ? 'Pick one below, or type any town'
                            : 'Type a city or town'
                    "
                    autocomplete="off"
                    :class="field"
                />
            </label>
            <div class="flex flex-wrap gap-1.5">
                <button
                    v-for="city in suggestions"
                    :key="city"
                    type="button"
                    class="rounded-full border px-2.5 py-1 text-xs font-normal transition-colors"
                    :class="
                        place.city === city
                            ? 'border-primary bg-primary text-primary-foreground'
                            : 'bg-card hover:border-foreground/30 hover:bg-muted'
                    "
                    @click="place.city = city"
                >
                    {{ city }}
                </button>
            </div>
        </div>
        <label
            v-if="place.city && !hideArea"
            class="grid gap-1.5 text-sm font-medium"
        >
            Neighborhood or ZIP
            <span class="sr-only">(optional)</span>
            <input
                v-model="place.area"
                maxlength="50"
                placeholder="Optional, to search a smaller area"
                :class="field"
            />
        </label>

        <p
            class="flex items-start gap-2 rounded-lg bg-muted/60 p-2.5 text-sm"
            aria-live="polite"
        >
            <MapPin class="mt-0.5 size-4 shrink-0 text-primary" />
            <span v-if="location"
                >We will search in
                <span class="font-medium">{{ location }}</span></span
            >
            <span v-else class="text-muted-foreground">{{
                needsRegion && !place.region
                    ? `Start by choosing a ${country.regionLabel.toLowerCase()}.`
                    : 'Now choose or type a city.'
            }}</span>
        </p>
    </div>
</template>
