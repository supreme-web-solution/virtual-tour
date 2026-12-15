<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import { Calculator, Check, Copy, Download, LibraryBig } from '@lucide/vue';
import { computed, reactive, ref } from 'vue';
import { billingField } from '@/components/billing/types';
import InfoHint from '@/components/InfoHint.vue';
import PageHeader from '@/components/PageHeader.vue';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Textarea } from '@/components/ui/textarea';
import { formatMoney } from '@/lib/format';

type Resource = {
    id: number;
    category: string;
    title: string;
    summary: string | null;
    body: string;
};

const props = defineProps<{
    categories: Record<string, string>;
    resources: Resource[];
    currency: string;
}>();

const tab = ref('guide');
const tabs = computed(() => [
    ...Object.entries(props.categories).map(([value, label]) => ({
        value,
        label,
    })),
    { value: 'calculator', label: 'Price calculator' },
]);
const shown = computed(() =>
    props.resources.filter((resource) => resource.category === tab.value),
);

// Reading and adapting one resource. Edits stay in the browser.
const open = ref<Resource | null>(null);
const text = ref('');
const copied = ref(false);

function read(resource: Resource): void {
    open.value = resource;
    text.value = resource.body;
    copied.value = false;
}

async function copy(): Promise<void> {
    await navigator.clipboard.writeText(text.value);
    copied.value = true;
    setTimeout(() => (copied.value = false), 2000);
}

function download(): void {
    if (!open.value) {
        return;
    }

    const url = URL.createObjectURL(
        new Blob([text.value], { type: 'text/plain;charset=utf-8' }),
    );
    const link = document.createElement('a');
    link.href = url;
    link.download = `${open.value.title.toLowerCase().replace(/[^a-z0-9]+/g, '-')}.txt`;
    link.click();
    URL.revokeObjectURL(url);
}

// Price calculator
const job = reactive({
    setup: 100,
    spaces: 6,
    perSpace: 25,
    extras: 0,
    monthly: 15,
});

const cents = (value: number): number => Math.round((value || 0) * 100);
const jobTotal = computed(
    () =>
        cents(job.setup) +
        (job.spaces || 0) * cents(job.perSpace) +
        cents(job.extras),
);
const firstYear = computed(() => jobTotal.value + 12 * cents(job.monthly));

const fields = [
    {
        key: 'setup',
        label: 'Setup fee (visit and build)',
        placeholder: 'e.g. 100',
        hint: 'A one-time fee for visiting the property, taking the photos and building the tour. Enter it in dollars.',
    },
    {
        key: 'spaces',
        label: 'Number of rooms or spaces',
        placeholder: 'e.g. 6',
        hint: 'How many rooms or areas the client wants in the tour, such as bedrooms, kitchen and garden.',
    },
    {
        key: 'perSpace',
        label: 'Price per space',
        placeholder: 'e.g. 25',
        hint: 'What you charge for each room or area. It is multiplied by the number of spaces.',
    },
    {
        key: 'extras',
        label: 'Travel and extras',
        placeholder: 'e.g. 0',
        hint: 'Anything on top, like travel, rush delivery or a drone shot. Use 0 if there is nothing extra.',
    },
    {
        key: 'monthly',
        label: 'Hosting per month',
        placeholder: 'e.g. 15',
        hint: 'What you charge each month to keep the tour online. It is counted for 12 months in the first-year total.',
    },
] as const;
</script>

<template>
    <Head title="Resources" />

    <div class="flex flex-col gap-5 p-4 sm:p-6">
        <PageHeader
            title="Resources"
            :icon="LibraryBig"
            tone="violet"
            description="Guides, sales scripts and templates to help you win and deliver work."
        />

        <div class="flex flex-wrap gap-1.5">
            <button
                v-for="item in tabs"
                :key="item.value"
                type="button"
                class="rounded-full border px-3 py-1.5 text-sm transition-colors"
                :class="
                    tab === item.value
                        ? 'border-primary bg-primary text-primary-foreground'
                        : 'bg-card text-muted-foreground hover:text-foreground'
                "
                @click="tab = item.value"
            >
                {{ item.label }}
            </button>
        </div>

        <div
            v-if="tab === 'calculator'"
            class="grid max-w-3xl gap-4 rounded-xl border bg-card p-5 sm:grid-cols-2"
        >
            <div class="space-y-3">
                <div
                    v-for="field in fields"
                    :key="field.key"
                    class="grid gap-1.5 text-sm font-medium"
                >
                    <label
                        :for="`calc-${field.key}`"
                        class="flex items-center gap-1.5"
                    >
                        {{ field.label }}
                        <InfoHint :text="field.hint" />
                    </label>
                    <div class="relative">
                        <span
                            v-if="field.key !== 'spaces'"
                            class="pointer-events-none absolute top-1/2 left-3 -translate-y-1/2 text-muted-foreground"
                            >$</span
                        >
                        <input
                            :id="`calc-${field.key}`"
                            v-model.number="job[field.key]"
                            type="number"
                            min="0"
                            inputmode="decimal"
                            :placeholder="field.placeholder"
                            :class="[
                                billingField,
                                field.key !== 'spaces' ? 'pl-7' : '',
                            ]"
                        />
                    </div>
                </div>
            </div>
            <div class="flex flex-col gap-3 rounded-lg bg-muted p-4">
                <p class="flex items-center gap-2 text-sm font-semibold">
                    <Calculator class="size-4" /> What to quote
                </p>
                <div>
                    <p class="text-xs text-muted-foreground">Job price</p>
                    <p class="text-2xl font-semibold">
                        {{ formatMoney(jobTotal, currency) }}
                    </p>
                </div>
                <div>
                    <p class="text-xs text-muted-foreground">
                        50% deposit before the visit
                    </p>
                    <p class="font-semibold">
                        {{ formatMoney(Math.round(jobTotal / 2), currency) }}
                    </p>
                </div>
                <div>
                    <p class="text-xs text-muted-foreground">
                        Worth to you in the first year, with hosting
                    </p>
                    <p class="font-semibold">
                        {{ formatMoney(firstYear, currency) }}
                    </p>
                </div>
            </div>
        </div>

        <ul v-else class="grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
            <li v-for="resource in shown" :key="resource.id">
                <button
                    type="button"
                    class="h-full w-full rounded-xl border bg-card p-4 text-left transition-colors hover:border-primary"
                    @click="read(resource)"
                >
                    <span class="block text-sm font-semibold">{{
                        resource.title
                    }}</span>
                    <span class="mt-1 block text-sm text-muted-foreground">{{
                        resource.summary
                    }}</span>
                </button>
            </li>
            <li
                v-if="!shown.length"
                class="text-sm text-muted-foreground sm:col-span-2"
            >
                Nothing here yet.
            </li>
        </ul>

        <Dialog
            :open="open !== null"
            @update:open="(value) => !value && (open = null)"
        >
            <DialogContent class="sm:max-w-2xl">
                <DialogHeader>
                    <DialogTitle>{{ open?.title }}</DialogTitle>
                    <DialogDescription
                        >Change anything you like, then copy or download it.
                        Changes are not saved here.</DialogDescription
                    >
                </DialogHeader>
                <Textarea
                    v-model="text"
                    aria-label="Content"
                    class="h-[55svh] resize-none text-sm leading-relaxed"
                />
                <div class="flex justify-end gap-2">
                    <Button variant="outline" @click="download"
                        ><Download /> Download</Button
                    >
                    <Button @click="copy">
                        <Check v-if="copied" />
                        <Copy v-else />
                        {{ copied ? 'Copied' : 'Copy' }}
                    </Button>
                </div>
            </DialogContent>
        </Dialog>
    </div>
</template>
