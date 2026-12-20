<script setup lang="ts">
import { useForm } from '@inertiajs/vue3';
import { Loader2, Search } from '@lucide/vue';
import { computed, ref, watch } from 'vue';
import BusinessTypePicker from '@/components/discover/BusinessTypePicker.vue';
import { BUSINESS_TYPES } from '@/components/discover/businessTypes';
import LocationPicker from '@/components/discover/LocationPicker.vue';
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
import decisionMakers from '@/routes/decision-makers';

const props = defineProps<{
    /** What the form starts with each time it opens. */
    initial: {
        terms: string[];
        location: string;
        max_results: number;
        people_per_company: number;
    };
    recentLocations: string[];
    remaining: number | null;
    available: boolean;
}>();

const open = defineModel<boolean>('open', { required: true });

const what = ref<string[]>([]);
const form = useForm({
    location: '',
    max_results: '20',
    people_per_company: '3',
});

watch(
    open,
    (isOpen) => {
        if (isOpen) {
            what.value = [...props.initial.terms];
            form.clearErrors();
            form.location = props.initial.location;
            form.max_results = String(props.initial.max_results);
            form.people_per_company = String(props.initial.people_per_company);
        }
    },
    { immediate: true },
);

const sizeOptions = [
    { value: '20', label: '20 businesses' },
    { value: '50', label: '50 businesses' },
];
const peopleOptions = [
    { value: '1', label: 'The top person' },
    { value: '3', label: 'Up to 3 people' },
    { value: '5', label: 'Up to 5 people' },
];

const ready = computed(
    () => what.value.length > 0 && form.location.trim().length >= 2,
);
const typeError = computed(
    () =>
        Object.entries(form.errors as Record<string, string>).find(([key]) =>
            key.startsWith('terms'),
        )?.[1],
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
    })).post(decisionMakers.store.url(), {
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
                <DialogTitle>Find decision makers</DialogTitle>
                <DialogDescription
                    >Choose a kind of business and a place. We find businesses
                    with a website, then who owns or runs each
                    one.</DialogDescription
                >
            </DialogHeader>

            <form class="flex min-h-0 flex-col" @submit.prevent="submit">
                <div class="space-y-6 overflow-y-auto p-5">
                    <section class="space-y-2">
                        <h3 class="text-sm font-semibold">
                            1. What kind of business?
                        </h3>
                        <BusinessTypePicker v-model="what" />
                        <InputError :message="typeError" />
                    </section>

                    <section class="space-y-2">
                        <h3 class="text-sm font-semibold">2. Where?</h3>
                        <LocationPicker
                            v-model="form.location"
                            :recent="recentLocations"
                        />
                        <InputError :message="form.errors.location" />
                    </section>

                    <section class="space-y-3">
                        <h3 class="text-sm font-semibold">3. How many?</h3>
                        <div class="grid gap-3 sm:grid-cols-2">
                            <div class="grid gap-1.5 text-sm font-medium">
                                Businesses to look at
                                <NativeSelect
                                    v-model="form.max_results"
                                    :options="sizeOptions"
                                    aria-label="Businesses"
                                />
                            </div>
                            <div class="grid gap-1.5 text-sm font-medium">
                                People per business
                                <NativeSelect
                                    v-model="form.people_per_company"
                                    :options="peopleOptions"
                                    aria-label="People per business"
                                />
                            </div>
                        </div>
                        <p class="text-xs text-muted-foreground">
                            Only businesses with a website are searched, since
                            that is how we find their people. The most senior
                            people come first. Small shops may have none listed.
                        </p>
                        <InputError
                            :message="
                                form.errors.max_results ||
                                form.errors.people_per_company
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
