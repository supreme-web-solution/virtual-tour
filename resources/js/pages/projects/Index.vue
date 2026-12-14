<script setup lang="ts">
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import {
    CheckCircle2,
    FolderKanban as HeaderIcon,
    Loader2,
    Plus,
} from '@lucide/vue';
import { computed, ref } from 'vue';
import EmptyState from '@/components/EmptyState.vue';
import InputError from '@/components/InputError.vue';
import NativeSelect from '@/components/NativeSelect.vue';
import PageHeader from '@/components/PageHeader.vue';
import { projectStatusClasses } from '@/components/projects/status';
import type { ProjectStatus } from '@/components/projects/status';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { formatDate, timeAgo } from '@/lib/format';
import projectRoutes from '@/routes/projects';
import type { Option } from '@/types';

type Row = {
    id: string;
    title: string;
    client: string;
    status: ProjectStatus;
    approved: boolean;
    assignee: string | null;
    due_date: string | null;
    updated_at: string | null;
};

const props = defineProps<{
    projects: Row[];
    counts: Record<ProjectStatus, number>;
    statuses: { value: ProjectStatus; label: string }[];
    filters: { status: ProjectStatus | null };
    clients: Option[];
    canEdit: boolean;
}>();

const total = computed(() =>
    Object.values(props.counts).reduce((sum, n) => sum + n, 0),
);
const tabs = computed(() => [
    { value: null, label: 'All', count: total.value },
    ...props.statuses.map((status) => ({
        ...status,
        count: props.counts[status.value] ?? 0,
    })),
]);
const label = (status: ProjectStatus) =>
    props.statuses.find((option) => option.value === status)?.label ?? status;

function filter(status: ProjectStatus | null): void {
    router.get(
        projectRoutes.index.url({ query: status ? { status } : {} }),
        {},
        { preserveScroll: true, preserveState: true },
    );
}

const open = ref(false);
const form = useForm({ client: '', title: '' });

function create(): void {
    form.post(projectRoutes.store.url());
}
</script>

<template>
    <Head title="Projects" />

    <div class="flex flex-col gap-5 p-4 sm:p-6">
        <PageHeader
            title="Projects"
            :icon="HeaderIcon"
            tone="violet"
            description="The work you're doing for clients, from deposit to delivery."
        >
            <Button v-if="canEdit && clients.length" @click="open = true"
                ><Plus /> New project</Button
            >
        </PageHeader>

        <EmptyState
            v-if="!total"
            :icon="HeaderIcon"
            title="No projects yet"
            description="A project starts by itself when a client accepts a proposal. You can also add one for a client you already have."
        >
            <Button v-if="canEdit && clients.length" @click="open = true"
                ><Plus /> New project</Button
            >
        </EmptyState>

        <template v-else>
            <div class="flex flex-wrap gap-1.5">
                <button
                    v-for="tab in tabs"
                    :key="tab.label"
                    type="button"
                    class="rounded-full border px-3 py-1 text-sm transition-colors"
                    :class="
                        filters.status === tab.value
                            ? 'border-primary bg-primary text-primary-foreground'
                            : 'bg-card text-muted-foreground hover:text-foreground'
                    "
                    @click="filter(tab.value)"
                >
                    {{ tab.label }}
                    <span class="ml-1 opacity-70">{{ tab.count }}</span>
                </button>
            </div>

            <div class="grid gap-3 md:grid-cols-2 xl:grid-cols-3">
                <Link
                    v-for="project in projects"
                    :key="project.id"
                    :href="projectRoutes.show(project.id)"
                    class="space-y-3 rounded-xl border bg-card p-4 shadow-xs transition-colors hover:border-primary/50"
                >
                    <div class="flex items-start justify-between gap-2">
                        <div class="min-w-0">
                            <p class="truncate font-medium">
                                {{ project.title }}
                            </p>
                            <p class="truncate text-sm text-muted-foreground">
                                {{ project.client }}
                            </p>
                        </div>
                        <span
                            class="shrink-0 rounded-full px-2 py-0.5 text-xs font-medium"
                            :class="projectStatusClasses[project.status]"
                            >{{ label(project.status) }}</span
                        >
                    </div>
                    <p
                        v-if="
                            project.approved &&
                            project.status === 'client_review'
                        "
                        class="flex items-center gap-1 text-xs font-medium text-emerald-600 dark:text-emerald-400"
                    >
                        <CheckCircle2 class="size-3.5" /> Client approved
                    </p>
                    <p class="text-xs text-muted-foreground">
                        {{ project.assignee ?? 'Unassigned' }}
                        <template v-if="project.due_date">
                            · due {{ formatDate(project.due_date) }}</template
                        >
                        · updated {{ timeAgo(project.updated_at) }}
                    </p>
                </Link>
            </div>
            <p
                v-if="!projects.length"
                class="py-8 text-center text-sm text-muted-foreground"
            >
                No projects in this stage.
            </p>
        </template>

        <Dialog v-model:open="open">
            <DialogContent>
                <DialogHeader>
                    <DialogTitle>New project</DialogTitle>
                    <DialogDescription
                        >Work you're doing for one of your
                        clients.</DialogDescription
                    >
                </DialogHeader>
                <form class="space-y-4" @submit.prevent="create">
                    <label class="grid gap-1.5 text-sm font-medium">
                        Client
                        <NativeSelect
                            v-model="form.client"
                            :options="clients"
                            placeholder="Choose a client"
                        />
                        <InputError :message="form.errors.client" />
                    </label>
                    <label class="grid gap-1.5 text-sm font-medium">
                        Title
                        <Input
                            v-model="form.title"
                            placeholder="e.g. Virtual tour of the new wing"
                        />
                        <InputError :message="form.errors.title" />
                    </label>
                    <DialogFooter>
                        <Button
                            type="submit"
                            :disabled="
                                form.processing || !form.client || !form.title
                            "
                        >
                            <Loader2
                                v-if="form.processing"
                                class="animate-spin"
                            />
                            Create
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    </div>
</template>
