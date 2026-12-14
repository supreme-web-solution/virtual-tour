<script setup lang="ts">
import { Head, router, useForm } from '@inertiajs/vue3';
import { LibraryBig, Pencil, Plus, Trash2 } from '@lucide/vue';
import { ref } from 'vue';
import { billingField } from '@/components/billing/types';
import InputError from '@/components/InputError.vue';
import NativeSelect from '@/components/NativeSelect.vue';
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
import admin from '@/routes/admin';

type Resource = {
    id: number;
    category: string;
    title: string;
    summary: string | null;
    body: string;
    position: number;
    is_published: boolean;
};

const props = defineProps<{
    categories: { value: string; label: string }[];
    resources: Resource[];
}>();

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Admin', href: admin.dashboard() },
            { title: 'Resources', href: admin.resources.index() },
        ],
    },
});

const open = ref(false);
const editing = ref<number | null>(null);
const form = useForm({
    category: 'guide',
    title: '',
    summary: '',
    body: '',
    position: 0,
    is_published: true,
});

function edit(resource: Resource | null): void {
    editing.value = resource?.id ?? null;
    form.clearErrors();
    form.category = resource?.category ?? 'guide';
    form.title = resource?.title ?? '';
    form.summary = resource?.summary ?? '';
    form.body = resource?.body ?? '';
    form.position = resource?.position ?? props.resources.length;
    form.is_published = resource?.is_published ?? true;
    open.value = true;
}

function save(): void {
    const options = {
        preserveScroll: true,
        onSuccess: () => (open.value = false),
    };

    if (editing.value === null) {
        form.post(admin.resources.store.url(), options);
    } else {
        form.put(admin.resources.update.url(editing.value), options);
    }
}

function remove(resource: Resource): void {
    if (confirm(`Delete "${resource.title}" for every agency?`)) {
        router.delete(admin.resources.destroy.url(resource.id), {
            preserveScroll: true,
        });
    }
}

const label = (value: string): string =>
    props.categories.find((category) => category.value === value)?.label ??
    value;
</script>

<template>
    <Head title="Resources · Admin" />

    <div class="flex flex-1 flex-col gap-6 p-4 md:p-6">
        <PageHeader
            title="Resources"
            :icon="LibraryBig"
            tone="violet"
            description="What every agency sees in its resource centre. Write {agency} where its name should appear."
        >
            <Button @click="edit(null)"><Plus /> New resource</Button>
        </PageHeader>

        <ul class="divide-y rounded-xl border bg-card">
            <li
                v-for="resource in resources"
                :key="resource.id"
                class="flex flex-wrap items-center gap-3 p-4"
            >
                <div class="min-w-48 flex-1">
                    <p class="text-sm font-medium">
                        {{ resource.title }}
                        <span
                            v-if="!resource.is_published"
                            class="text-muted-foreground"
                            >(hidden)</span
                        >
                    </p>
                    <p class="text-xs text-muted-foreground">
                        {{ label(resource.category) }} · {{ resource.summary }}
                    </p>
                </div>
                <Button size="sm" variant="ghost" @click="edit(resource)"
                    ><Pencil /> Edit</Button
                >
                <Button
                    size="icon"
                    variant="ghost"
                    :aria-label="`Delete ${resource.title}`"
                    @click="remove(resource)"
                    ><Trash2
                /></Button>
            </li>
        </ul>

        <Dialog v-model:open="open">
            <DialogContent class="max-h-[90svh] overflow-y-auto sm:max-w-2xl">
                <DialogHeader>
                    <DialogTitle>{{
                        editing === null ? 'New resource' : 'Edit resource'
                    }}</DialogTitle>
                    <DialogDescription
                        >Plain text. Agencies can copy and adapt
                        it.</DialogDescription
                    >
                </DialogHeader>
                <form class="space-y-3" @submit.prevent="save">
                    <div class="grid gap-3 sm:grid-cols-[1fr_7rem]">
                        <label class="grid gap-1.5 text-sm font-medium">
                            Type
                            <NativeSelect
                                v-model="form.category"
                                :options="categories"
                            />
                        </label>
                        <label class="grid gap-1.5 text-sm font-medium">
                            Order
                            <input
                                v-model.number="form.position"
                                type="number"
                                min="0"
                                :class="billingField"
                            />
                        </label>
                    </div>
                    <label class="grid gap-1.5 text-sm font-medium">
                        Title
                        <input v-model="form.title" :class="billingField" />
                        <InputError :message="form.errors.title" />
                    </label>
                    <label class="grid gap-1.5 text-sm font-medium">
                        Short description
                        <input v-model="form.summary" :class="billingField" />
                        <InputError :message="form.errors.summary" />
                    </label>
                    <label class="grid gap-1.5 text-sm font-medium">
                        Content
                        <Textarea v-model="form.body" rows="12" />
                        <InputError :message="form.errors.body" />
                    </label>
                    <label class="flex items-center gap-2 text-sm">
                        <input
                            v-model="form.is_published"
                            type="checkbox"
                            class="size-4 accent-primary"
                        />
                        Show to agencies
                    </label>
                    <Button
                        type="submit"
                        class="w-full"
                        :disabled="form.processing"
                        >Save</Button
                    >
                </form>
            </DialogContent>
        </Dialog>
    </div>
</template>
