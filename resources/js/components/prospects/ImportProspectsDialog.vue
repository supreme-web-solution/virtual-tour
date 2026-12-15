<script setup lang="ts">
import { useForm } from '@inertiajs/vue3';
import {
    CircleCheck,
    CloudUpload,
    FileSpreadsheet,
    FileText,
    Loader2,
    Upload,
    X,
} from '@lucide/vue';
import { computed, ref } from 'vue';
import InfoHint from '@/components/InfoHint.vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import prospectRoutes from '@/routes/prospects';

/**
 * Brings a list of businesses in from a spreadsheet. People can download a
 * ready-to-fill template first, then drop their file here.
 */
defineProps<{ limit: number }>();
const open = defineModel<boolean>('open', { required: true });

const form = useForm<{ file: File | null }>({ file: null });
const dragging = ref(false);
const input = ref<HTMLInputElement | null>(null);

const accepted = ['csv', 'txt', 'xlsx', 'xlsm'];

const extension = computed(
    () => form.file?.name.split('.').pop()?.toLowerCase() ?? '',
);
const unsupported = computed(
    () => form.file !== null && !accepted.includes(extension.value),
);
const isExcel = computed(() => ['xlsx', 'xlsm'].includes(extension.value));

const columns = [
    { name: 'Business name', required: true },
    { name: 'Contact name' },
    { name: 'Email' },
    { name: 'Phone' },
    { name: 'Website' },
    { name: 'Address' },
    { name: 'City' },
    { name: 'Country' },
    { name: 'Category' },
    { name: 'Rating' },
    { name: 'Reviews' },
    { name: 'Notes' },
];

function size(bytes: number): string {
    return bytes < 1024 * 1024
        ? `${Math.max(1, Math.round(bytes / 1024))} KB`
        : `${(bytes / 1024 / 1024).toFixed(1)} MB`;
}

function choose(file: File | null | undefined): void {
    form.clearErrors();
    form.file = file ?? null;
}

function onDrop(event: DragEvent): void {
    dragging.value = false;
    choose(event.dataTransfer?.files?.[0]);
}

function submit(): void {
    form.post(prospectRoutes.import.url(), {
        forceFormData: true,
        preserveScroll: true,
        onSuccess: () => {
            open.value = false;
            form.reset();
        },
    });
}

function close(value: boolean): void {
    open.value = value;

    if (!value) {
        form.reset();
        form.clearErrors();
    }
}
</script>

<template>
    <Dialog :open="open" @update:open="close">
        <DialogContent class="max-h-[90vh] gap-5 overflow-y-auto sm:max-w-lg">
            <DialogHeader>
                <DialogTitle>Import prospects</DialogTitle>
                <DialogDescription>
                    Bring in a list of businesses from a spreadsheet. Up to
                    {{ limit }} rows. Businesses already in your list are
                    skipped.
                </DialogDescription>
            </DialogHeader>

            <section class="space-y-2">
                <p class="flex items-center gap-2 text-sm font-medium">
                    <span
                        class="grid size-5 place-items-center rounded-full bg-primary/10 text-xs text-primary"
                        >1</span
                    >
                    Start from a template
                    <InfoHint
                        text="Open the template, replace the example rows with your own businesses and keep the first row (the headings) as it is."
                    />
                </p>
                <div class="grid gap-2 sm:grid-cols-2">
                    <a
                        :href="prospectRoutes.import.template.url('xlsx')"
                        class="flex items-center gap-3 rounded-xl border bg-card p-3 text-sm shadow-xs transition hover:border-foreground/30 hover:shadow-sm"
                        download
                    >
                        <span
                            class="grid size-9 shrink-0 place-items-center rounded-lg bg-emerald-500/10 text-emerald-600"
                            ><FileSpreadsheet class="size-4.5"
                        /></span>
                        <span class="min-w-0">
                            <span class="block font-medium"
                                >Excel template</span
                            >
                            <span class="block text-xs text-muted-foreground"
                                >.xlsx</span
                            >
                        </span>
                    </a>
                    <a
                        :href="prospectRoutes.import.template.url('csv')"
                        class="flex items-center gap-3 rounded-xl border bg-card p-3 text-sm shadow-xs transition hover:border-foreground/30 hover:shadow-sm"
                        download
                    >
                        <span
                            class="grid size-9 shrink-0 place-items-center rounded-lg bg-sky-500/10 text-sky-600"
                            ><FileText class="size-4.5"
                        /></span>
                        <span class="min-w-0">
                            <span class="block font-medium">CSV template</span>
                            <span class="block text-xs text-muted-foreground"
                                >.csv</span
                            >
                        </span>
                    </a>
                </div>
                <div class="flex flex-wrap gap-1.5 pt-1">
                    <span
                        v-for="column in columns"
                        :key="column.name"
                        class="rounded-full border px-2 py-0.5 text-xs"
                        :class="
                            column.required
                                ? 'border-primary/40 bg-primary/5 text-primary'
                                : 'text-muted-foreground'
                        "
                        >{{ column.name
                        }}<template v-if="column.required"> *</template></span
                    >
                </div>
                <p class="text-xs text-muted-foreground">
                    Only the business name is needed. Other headings are matched
                    by name, so exports from most tools work as they are.
                </p>
            </section>

            <form class="space-y-3" @submit.prevent="submit">
                <p class="flex items-center gap-2 text-sm font-medium">
                    <span
                        class="grid size-5 place-items-center rounded-full bg-primary/10 text-xs text-primary"
                        >2</span
                    >
                    Add your file
                </p>

                <input
                    ref="input"
                    type="file"
                    class="sr-only"
                    accept=".csv,.txt,.xlsx,.xlsm,text/csv"
                    @change="
                        choose(($event.target as HTMLInputElement).files?.[0])
                    "
                />

                <button
                    v-if="!form.file"
                    type="button"
                    class="flex w-full flex-col items-center justify-center gap-2 rounded-xl border-2 border-dashed bg-card px-4 py-8 text-center transition-colors focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                    :class="
                        dragging
                            ? 'border-primary bg-primary/5'
                            : 'border-border hover:border-foreground/30'
                    "
                    @click="input?.click()"
                    @dragover.prevent="dragging = true"
                    @dragleave.prevent="dragging = false"
                    @drop.prevent="onDrop"
                >
                    <CloudUpload class="size-7 text-muted-foreground" />
                    <span class="text-sm font-medium"
                        >Drop your file here or click to browse</span
                    >
                    <span class="text-xs text-muted-foreground"
                        >Excel (.xlsx, .xlsm) or CSV · up to 5 MB</span
                    >
                </button>

                <div
                    v-else
                    class="flex items-center gap-3 rounded-xl border bg-card p-3"
                    :class="unsupported ? 'border-destructive/50' : ''"
                >
                    <span
                        class="grid size-10 shrink-0 place-items-center rounded-lg"
                        :class="
                            isExcel
                                ? 'bg-emerald-500/10 text-emerald-600'
                                : 'bg-sky-500/10 text-sky-600'
                        "
                    >
                        <FileSpreadsheet v-if="isExcel" class="size-5" />
                        <FileText v-else class="size-5" />
                    </span>
                    <div class="min-w-0 flex-1">
                        <p class="truncate text-sm font-medium">
                            {{ form.file.name }}
                        </p>
                        <p
                            class="flex items-center gap-1 text-xs text-muted-foreground"
                        >
                            <CircleCheck
                                v-if="!unsupported"
                                class="size-3 text-emerald-600"
                            />
                            {{
                                unsupported
                                    ? 'This type of file cannot be imported'
                                    : `${size(form.file.size)} · ready to import`
                            }}
                        </p>
                    </div>
                    <Button
                        type="button"
                        size="icon-sm"
                        variant="ghost"
                        aria-label="Remove file"
                        @click="choose(null)"
                    >
                        <X />
                    </Button>
                </div>

                <p v-if="unsupported" class="text-sm text-destructive">
                    Use an Excel file (.xlsx or .xlsm) or a CSV. Older .xls
                    files can be saved as .xlsx first.
                </p>
                <InputError :message="form.errors.file" />

                <DialogFooter>
                    <Button type="button" variant="ghost" @click="close(false)"
                        >Cancel</Button
                    >
                    <Button
                        type="submit"
                        :disabled="!form.file || unsupported || form.processing"
                    >
                        <Loader2 v-if="form.processing" class="animate-spin" />
                        <Upload v-else />
                        {{ form.processing ? 'Importing…' : 'Import' }}
                    </Button>
                </DialogFooter>
            </form>
        </DialogContent>
    </Dialog>
</template>
