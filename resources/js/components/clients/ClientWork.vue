<script setup lang="ts">
import { Link, router, useForm } from '@inertiajs/vue3';
import {
    Check,
    Copy,
    Eye,
    FolderKanban,
    Loader2,
    Mail,
    Plus,
} from '@lucide/vue';
import { ref } from 'vue';
import InputError from '@/components/InputError.vue';
import { projectStatusClasses } from '@/components/projects/status';
import type { ProjectStatus } from '@/components/projects/status';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { timeAgo } from '@/lib/format';
import clientRoutes from '@/routes/clients';
import projectRoutes from '@/routes/projects';

/**
 * A client's projects and their private portal link.
 */
const props = defineProps<{
    clientId: string;
    hasEmail: boolean;
    portal: { url: string | null; viewed_at: string | null };
    projects: {
        id: string;
        title: string;
        status: ProjectStatus;
        status_label: string;
    }[];
    canEdit: boolean;
}>();

const adding = ref(false);
const project = useForm({ client: props.clientId, title: '' });

function createProject(): void {
    project.post(projectRoutes.store.url());
}

const portalForm = useForm({ action: 'enable' });

function portalAction(action: 'enable' | 'email' | 'reset' | 'disable'): void {
    const warnings = {
        reset: 'Make a new link? The old one stops working.',
        disable: 'Switch the client page off? Their link stops working.',
    };

    if (
        (action === 'reset' || action === 'disable') &&
        !confirm(warnings[action])
    ) {
        return;
    }

    portalForm.action = action;
    portalForm.post(clientRoutes.portal.url(props.clientId), {
        preserveScroll: true,
    });
}

const copied = ref(false);

async function copy(): Promise<void> {
    await navigator.clipboard.writeText(props.portal.url ?? '');
    copied.value = true;
    setTimeout(() => (copied.value = false), 2000);
}

function open(id: string): void {
    router.visit(projectRoutes.show.url(id));
}
</script>

<template>
    <div class="grid items-start gap-6 lg:grid-cols-[minmax(0,1fr)_24rem]">
        <section class="space-y-3 rounded-xl border bg-card p-4">
            <div class="flex items-center justify-between gap-2">
                <h2 class="flex items-center gap-2 text-sm font-semibold">
                    <FolderKanban class="size-4" /> Projects
                </h2>
                <Button
                    v-if="canEdit && !adding"
                    size="sm"
                    variant="outline"
                    @click="adding = true"
                    ><Plus /> New project</Button
                >
            </div>
            <form
                v-if="adding"
                class="space-y-2"
                @submit.prevent="createProject"
            >
                <div class="flex gap-2">
                    <Input
                        v-model="project.title"
                        placeholder="Project title"
                        aria-label="Project title"
                    />
                    <Button
                        type="submit"
                        :disabled="project.processing || !project.title.trim()"
                    >
                        <Loader2
                            v-if="project.processing"
                            class="animate-spin"
                        />
                        Create
                    </Button>
                </div>
                <InputError :message="project.errors.title" />
            </form>
            <p v-if="!projects.length" class="text-sm text-muted-foreground">
                No projects yet.
            </p>
            <ul v-else class="divide-y">
                <li
                    v-for="row in projects"
                    :key="row.id"
                    class="flex cursor-pointer items-center justify-between gap-2 py-2.5"
                    @click="open(row.id)"
                >
                    <Link
                        :href="projectRoutes.show(row.id)"
                        class="truncate text-sm font-medium hover:underline"
                        @click.stop
                        >{{ row.title }}</Link
                    >
                    <span
                        class="shrink-0 rounded-full px-2 py-0.5 text-xs font-medium"
                        :class="projectStatusClasses[row.status]"
                        >{{ row.status_label }}</span
                    >
                </li>
            </ul>
        </section>

        <section class="space-y-3 rounded-xl border bg-card p-4 text-sm">
            <div>
                <h2 class="font-semibold">Client page</h2>
                <p class="text-xs text-muted-foreground">
                    A private page in your branding with their tours, progress,
                    approvals and messages. Anyone with the link can see it.
                </p>
            </div>
            <template v-if="portal.url">
                <p class="text-xs text-muted-foreground">
                    {{
                        portal.viewed_at
                            ? `Last opened ${timeAgo(portal.viewed_at)}`
                            : 'Not opened yet'
                    }}
                </p>
                <div class="flex flex-wrap gap-2">
                    <Button size="sm" variant="outline" @click="copy">
                        <Check v-if="copied" />
                        <Copy v-else />
                        {{ copied ? 'Copied' : 'Copy link' }}
                    </Button>
                    <Button size="sm" variant="outline" as-child
                        ><a :href="portal.url" target="_blank" rel="noopener"
                            ><Eye /> Open</a
                        ></Button
                    >
                    <Button
                        v-if="canEdit"
                        size="sm"
                        variant="outline"
                        :disabled="portalForm.processing || !hasEmail"
                        @click="portalAction('email')"
                        ><Mail /> Email it</Button
                    >
                </div>
                <div v-if="canEdit" class="flex gap-3 text-xs">
                    <button
                        type="button"
                        class="text-muted-foreground hover:underline"
                        @click="portalAction('reset')"
                    >
                        New link
                    </button>
                    <button
                        type="button"
                        class="text-destructive hover:underline"
                        @click="portalAction('disable')"
                    >
                        Switch off
                    </button>
                </div>
            </template>
            <Button
                v-else-if="canEdit"
                size="sm"
                :disabled="portalForm.processing"
                @click="portalAction('enable')"
                >Switch on</Button
            >
            <p v-else class="text-muted-foreground">Switched off.</p>
            <InputError :message="portalForm.errors.action" />
        </section>
    </div>
</template>
