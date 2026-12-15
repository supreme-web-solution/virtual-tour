<script setup lang="ts">
import { Check, Search, X } from '@lucide/vue';
import { computed, ref } from 'vue';
import { BUSINESS_GROUPS, BUSINESS_TYPES } from './businessTypes';

const MAX = 5;

/** The words searched for on the map, one entry per kind of business. */
const chosen = defineModel<string[]>({ required: true });

const filter = ref('');
const term = computed(() => filter.value.trim());

const groupOf = (value: string): string | undefined =>
    BUSINESS_GROUPS.find((group) =>
        group.types.some((type) => type.query === value),
    )?.name;

/** The tab being looked at: it opens on the current choice. */
const tab = ref(groupOf(chosen.value[0] ?? '') ?? BUSINESS_GROUPS[0].name);

const groups = computed(() => {
    const needle = term.value.toLowerCase();

    if (!needle) {
        return BUSINESS_GROUPS.filter((group) => group.name === tab.value);
    }

    return BUSINESS_GROUPS.map((group) => ({
        ...group,
        types: group.types.filter((type) =>
            `${type.label} ${type.query} ${group.name}`
                .toLowerCase()
                .includes(needle),
        ),
    })).filter((group) => group.types.length);
});

const full = computed(() => chosen.value.length >= MAX);
const labelOf = (value: string): string =>
    BUSINESS_TYPES.find((type) => type.query === value)?.label ?? value;

function toggle(value: string): void {
    if (chosen.value.includes(value)) {
        chosen.value = chosen.value.filter((item) => item !== value);
    } else if (!full.value) {
        chosen.value = [...chosen.value, value];
    }
}

function useTyped(): void {
    const value = term.value;

    if (value && !chosen.value.includes(value) && !full.value) {
        chosen.value = [...chosen.value, value];
        filter.value = '';
    }
}

const chip = (selected: boolean): string =>
    `inline-flex items-center gap-1 rounded-full border px-3 py-1.5 text-sm transition-colors ${
        selected
            ? 'border-primary bg-primary text-primary-foreground'
            : 'bg-card hover:border-foreground/30 hover:bg-muted'
    }`;
</script>

<template>
    <div class="space-y-2">
        <label class="relative block">
            <span class="sr-only">Find or type a type of business</span>
            <Search
                class="pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2 text-muted-foreground"
            />
            <input
                v-model="filter"
                maxlength="100"
                placeholder="Search the list, or type your own and press Enter"
                class="h-10 w-full rounded-lg border border-input bg-card pr-3 pl-9 text-sm shadow-xs outline-none focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50"
                @keydown.enter.prevent="useTyped"
            />
        </label>

        <div class="rounded-lg border">
            <div
                v-if="!term"
                class="flex flex-wrap gap-1 border-b p-2"
                role="tablist"
                aria-label="Kinds of business"
            >
                <button
                    v-for="group in BUSINESS_GROUPS"
                    :key="group.name"
                    type="button"
                    role="tab"
                    :aria-selected="tab === group.name"
                    class="rounded-md px-2.5 py-1 text-xs font-medium transition-colors"
                    :class="
                        tab === group.name
                            ? 'bg-muted text-foreground'
                            : 'text-muted-foreground hover:text-foreground'
                    "
                    @click="tab = group.name"
                >
                    {{ group.name }}
                </button>
            </div>

            <div class="space-y-3 p-3">
                <button
                    v-if="term"
                    type="button"
                    :class="chip(false)"
                    class="border-dashed"
                    @click="useTyped"
                >
                    <Search class="size-3.5" /> Search for “{{ term }}”
                </button>

                <div v-for="group in groups" :key="group.name">
                    <p
                        v-if="term"
                        class="mb-1.5 text-xs font-medium text-muted-foreground"
                    >
                        {{ group.name }}
                    </p>
                    <div class="flex flex-wrap gap-1.5">
                        <button
                            v-for="type in group.types"
                            :key="type.query"
                            type="button"
                            :class="chip(chosen.includes(type.query))"
                            :aria-pressed="chosen.includes(type.query)"
                            :disabled="full && !chosen.includes(type.query)"
                            class="disabled:cursor-not-allowed disabled:opacity-40"
                            @click="toggle(type.query)"
                        >
                            <Check
                                v-if="chosen.includes(type.query)"
                                class="size-3.5"
                            />
                            {{ type.label }}
                        </button>
                    </div>
                </div>
            </div>
        </div>

        <div class="flex flex-wrap items-center gap-1.5 text-sm">
            <span class="text-muted-foreground">{{
                chosen.length ? 'Searching for:' : `Pick up to ${MAX} kinds.`
            }}</span>
            <button
                v-for="value in chosen"
                :key="value"
                type="button"
                class="inline-flex items-center gap-1 rounded-full bg-primary/10 px-2.5 py-1 text-xs font-medium hover:bg-primary/20"
                :aria-label="`Remove ${labelOf(value)}`"
                @click="toggle(value)"
            >
                {{ labelOf(value) }} <X class="size-3" />
            </button>
            <span v-if="full" class="text-xs text-muted-foreground"
                >That is the most for one search.</span
            >
        </div>
    </div>
</template>
