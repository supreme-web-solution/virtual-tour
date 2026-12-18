<script setup lang="ts">
import { useForm } from '@inertiajs/vue3';
import { Loader2, Search } from '@lucide/vue';
import { computed, watch } from 'vue';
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
import agentFinder from '@/routes/agent-finder';

const props = defineProps<{
    /** What the form starts with each time it opens. */
    initial: { location: string; max_results: number; contact: string };
    recentLocations: string[];
    remaining: number | null;
    available: boolean;
}>();

const open = defineModel<boolean>('open', { required: true });

const form = useForm({ location: '', max_results: '50', contact: 'email' });

watch(
    open,
    (isOpen) => {
        if (isOpen) {
            form.clearErrors();
            form.location = props.initial.location;
            form.max_results = String(props.initial.max_results);
            form.contact = props.initial.contact;
        }
    },
    { immediate: true },
);

const sizeOptions = [
    { value: '20', label: '20 agents' },
    { value: '50', label: '50 agents' },
    { value: '100', label: '100 agents' },
];
const contactOptions = [
    { value: 'email', label: 'An email address' },
    { value: 'phone', label: 'A phone number' },
    { value: 'any', label: 'Any contact details' },
];

const ready = computed(() => form.location.trim().length >= 2);
const outOfSearches = computed(() => props.remaining === 0);

function submit(): void {
    if (!ready.value) {
        return;
    }

    // Agents are listed in the United States only, so the country is implied.
    form.transform((data) => ({
        ...data,
        location: data.location.replace(/,\s*United States$/, ''),
    })).post(agentFinder.store.url(), {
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
                <DialogTitle>Find real estate agents</DialogTitle>
                <DialogDescription
                    >Choose a US city. We bring back the agents who work there,
                    with their brokerage and contact details.</DialogDescription
                >
            </DialogHeader>

            <form class="flex min-h-0 flex-col" @submit.prevent="submit">
                <div class="space-y-6 overflow-y-auto p-5">
                    <section class="space-y-2">
                        <h3 class="text-sm font-semibold">1. Where?</h3>
                        <LocationPicker
                            v-model="form.location"
                            :recent="recentLocations"
                            us-only
                        />
                        <InputError :message="form.errors.location" />
                    </section>

                    <section class="space-y-3">
                        <h3 class="text-sm font-semibold">2. Which agents?</h3>
                        <div class="grid gap-3 sm:grid-cols-2">
                            <div class="grid gap-1.5 text-sm font-medium">
                                Keep agents with
                                <NativeSelect
                                    v-model="form.contact"
                                    :options="contactOptions"
                                    aria-label="Contact details"
                                />
                            </div>
                            <div class="grid gap-1.5 text-sm font-medium">
                                How many to look up
                                <NativeSelect
                                    v-model="form.max_results"
                                    :options="sizeOptions"
                                    aria-label="How many"
                                />
                            </div>
                        </div>
                        <p class="text-xs text-muted-foreground">
                            The filter is applied after the lookup, so you may
                            see fewer agents than you asked for.
                        </p>
                        <InputError
                            :message="
                                form.errors.contact || form.errors.max_results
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
