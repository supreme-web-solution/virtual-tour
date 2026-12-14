<script setup lang="ts">
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import {
    ArrowLeft,
    Building2,
    CheckCircle2,
    Copy,
    Eye,
    Loader2,
    Mail,
    Pencil,
    Plus,
    Receipt,
    Send,
    Trash2,
} from '@lucide/vue';
import { computed, ref } from 'vue';
import InputError from '@/components/InputError.vue';
import NativeSelect from '@/components/NativeSelect.vue';
import { projectStatusClasses } from '@/components/projects/status';
import type {
    ProjectMessage,
    ProjectStatus,
} from '@/components/projects/status';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Textarea } from '@/components/ui/textarea';
import { timeAgo } from '@/lib/format';
import clientRoutes from '@/routes/clients';
import invoiceRoutes from '@/routes/invoices';
import projectRoutes from '@/routes/projects';
import proposalRoutes from '@/routes/proposals';
import propertyRoutes from '@/routes/properties';
import tourRoutes from '@/routes/tours';
import type { Option } from '@/types';

type Deliverable = { label: string; url: string | null; done: boolean };

const props = defineProps<{
    project: {
        id: string;
        title: string;
        status: ProjectStatus;
        due_date: string | null;
        assignee_id: string;
        property: string | null;
        property_name: string | null;
        deliverables: Deliverable[];
        notes: string | null;
        review_requested_at: string | null;
        approved_at: string | null;
        approved_by: string | null;
        delivered_at: string | null;
        proposal: { id: string; title: string } | null;
    };
    client: {
        id: string;
        name: string;
        email: string | null;
        portal_url: string | null;
        portal_viewed_at: string | null;
    };
    tours: {
        id: string;
        title: string;
        status: 'draft' | 'published';
        scenes: number;
    }[];
    messages: ProjectMessage[];
    statuses: { value: ProjectStatus; label: string }[];
    members: Option[];
    properties: Option[];
    canEdit: boolean;
}>();

const fieldClass =
    'h-9 w-full rounded-md border border-input bg-card px-3 text-sm font-normal shadow-xs outline-none focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50 disabled:opacity-60 dark:bg-input/30';

const form = useForm({
    title: props.project.title,
    assignee_id: props.project.assignee_id,
    property: props.project.property ?? '',
    due_date: props.project.due_date ?? '',
    notes: props.project.notes ?? '',
    deliverables: props.project.deliverables.map((item) => ({
        ...item,
        url: item.url ?? '',
    })),
});

function save(): void {
    form.put(projectRoutes.update.url(props.project.id), {
        preserveScroll: true,
        onSuccess: () => form.defaults(),
    });
}

function setStatus(status: string): void {
    router.patch(
        projectRoutes.status.url(props.project.id),
        { status },
        { preserveScroll: true },
    );
}

// Ask the client to approve
const reviewOpen = ref(false);
const review = useForm({ via: 'email', message: '' });
const canReview = computed(() => props.tours.some((tour) => tour.scenes > 0));

function sendReview(via: 'email' | 'link'): void {
    review.via = via;
    review.post(projectRoutes.review.url(props.project.id), {
        preserveScroll: true,
        onSuccess: () => {
            if (via === 'email') {
                reviewOpen.value = false;
                review.reset();
            }
        },
    });
}

const copied = ref(false);

async function copyPortal(): Promise<void> {
    if (!props.client.portal_url) {
        return;
    }

    await navigator.clipboard.writeText(props.client.portal_url);
    copied.value = true;
    setTimeout(() => (copied.value = false), 2000);
}

const reply = useForm({ body: '' });

function sendReply(): void {
    reply.post(projectRoutes.messages.url(props.project.id), {
        preserveScroll: true,
        onSuccess: () => reply.reset(),
    });
}

function destroy(): void {
    if (confirm('Delete this project and its messages?')) {
        router.delete(projectRoutes.destroy.url(props.project.id));
    }
}
</script>

<template>
    <Head :title="project.title" />

    <div class="flex flex-col gap-5 p-4 sm:p-6">
        <div class="flex flex-wrap items-start justify-between gap-3">
            <div class="min-w-0 space-y-1">
                <Link
                    :href="projectRoutes.index()"
                    class="inline-flex items-center gap-1 text-sm text-muted-foreground hover:text-foreground"
                    ><ArrowLeft class="size-4" /> Projects</Link
                >
                <h1 class="text-xl font-semibold">{{ project.title }}</h1>
                <p
                    class="flex flex-wrap items-center gap-x-2 text-sm text-muted-foreground"
                >
                    <span
                        class="rounded-full px-2 py-0.5 text-xs font-medium"
                        :class="projectStatusClasses[project.status]"
                        >{{
                            statuses.find((s) => s.value === project.status)
                                ?.label
                        }}</span
                    >
                    for
                    <Link
                        :href="clientRoutes.show(client.id)"
                        class="font-medium text-foreground hover:underline"
                        >{{ client.name }}</Link
                    >
                    <template v-if="project.proposal">
                        · from
                        <Link
                            :href="proposalRoutes.edit(project.proposal.id)"
                            class="hover:underline"
                            >the accepted proposal</Link
                        >
                    </template>
                </p>
            </div>
            <div class="flex flex-wrap items-center gap-2">
                <NativeSelect
                    :model-value="project.status"
                    :options="statuses"
                    :disabled="!canEdit"
                    class="w-48"
                    aria-label="Status"
                    @update:model-value="setStatus(String($event))"
                />
                <Button v-if="canEdit" @click="reviewOpen = true"
                    ><Send /> Request approval</Button
                >
                <Button v-if="canEdit" variant="outline" as-child>
                    <Link
                        :href="
                            invoiceRoutes.index.url({
                                query: { project: project.id },
                            })
                        "
                        ><Receipt /> Create invoice</Link
                    >
                </Button>
                <Button
                    v-if="canEdit"
                    variant="ghost"
                    size="icon"
                    aria-label="Delete project"
                    @click="destroy"
                    ><Trash2
                /></Button>
            </div>
        </div>

        <div
            v-if="project.approved_at"
            class="flex gap-3 rounded-xl border border-emerald-500/30 bg-emerald-500/5 p-4 text-sm"
        >
            <CheckCircle2 class="size-5 shrink-0 text-emerald-500" />
            <p>
                <span class="font-medium"
                    >{{ project.approved_by }} approved the work</span
                >
                {{ timeAgo(project.approved_at) }}.
                <template v-if="project.status === 'client_review'"
                    >Publish the tour, then move the project to
                    Published.</template
                >
            </p>
        </div>

        <div class="grid items-start gap-5 xl:grid-cols-[minmax(0,1fr)_22rem]">
            <div class="min-w-0 space-y-5">
                <!-- Tour -->
                <section class="space-y-3 rounded-xl border bg-card p-4">
                    <div class="flex items-center justify-between gap-2">
                        <h2 class="text-sm font-semibold">Tour</h2>
                        <Link
                            v-if="project.property"
                            :href="propertyRoutes.show(project.property)"
                            class="inline-flex items-center gap-1 text-sm text-muted-foreground hover:text-foreground"
                            ><Building2 class="size-4" />
                            {{ project.property_name }}</Link
                        >
                    </div>
                    <p
                        v-if="!project.property"
                        class="text-sm text-muted-foreground"
                    >
                        Choose the property this project is about (under
                        Details), then upload panoramas and build the tour
                        there.
                    </p>
                    <p
                        v-else-if="!tours.length"
                        class="text-sm text-muted-foreground"
                    >
                        No tour yet.
                        <Link
                            :href="propertyRoutes.show(project.property)"
                            class="font-medium text-primary hover:underline"
                            >Open the property</Link
                        >
                        to build one.
                    </p>
                    <ul v-else class="divide-y">
                        <li
                            v-for="tour in tours"
                            :key="tour.id"
                            class="flex flex-wrap items-center justify-between gap-2 py-2.5"
                        >
                            <div>
                                <p class="text-sm font-medium">
                                    {{ tour.title }}
                                </p>
                                <p class="text-xs text-muted-foreground">
                                    {{ tour.scenes }} scenes ·
                                    {{
                                        tour.status === 'published'
                                            ? 'Published'
                                            : 'Draft'
                                    }}
                                </p>
                            </div>
                            <div class="flex gap-2">
                                <Button size="sm" variant="outline" as-child
                                    ><a
                                        :href="tourRoutes.preview.url(tour.id)"
                                        target="_blank"
                                        rel="noopener"
                                        ><Eye /> Preview</a
                                    ></Button
                                >
                                <Button size="sm" variant="outline" as-child
                                    ><Link :href="tourRoutes.edit(tour.id)"
                                        ><Pencil /> Edit</Link
                                    ></Button
                                >
                            </div>
                        </li>
                    </ul>
                </section>

                <!-- Deliverables -->
                <section class="space-y-3 rounded-xl border bg-card p-4">
                    <div>
                        <h2 class="text-sm font-semibold">Deliverables</h2>
                        <p class="text-xs text-muted-foreground">
                            The client sees this list. Links become downloadable
                            once the project is Published or Delivered.
                        </p>
                    </div>
                    <fieldset :disabled="!canEdit" class="space-y-2">
                        <div
                            v-for="(item, index) in form.deliverables"
                            :key="index"
                            class="flex flex-wrap items-center gap-2"
                        >
                            <input
                                v-model="item.done"
                                type="checkbox"
                                aria-label="Done"
                                class="size-4 accent-primary"
                            />
                            <input
                                v-model="item.label"
                                placeholder="Deliverable"
                                aria-label="Deliverable"
                                :class="[fieldClass, 'min-w-40 flex-1']"
                            />
                            <input
                                v-model="item.url"
                                type="url"
                                placeholder="Download link (optional)"
                                aria-label="Download link"
                                :class="[fieldClass, 'min-w-40 flex-1']"
                            />
                            <Button
                                v-if="canEdit"
                                variant="ghost"
                                size="icon"
                                aria-label="Remove"
                                @click="form.deliverables.splice(index, 1)"
                                ><Trash2
                            /></Button>
                        </div>
                    </fieldset>
                    <InputError
                        :message="
                            Object.values(
                                form.errors as Record<string, string>,
                            )[0]
                        "
                    />
                    <div v-if="canEdit" class="flex justify-between gap-2">
                        <Button
                            variant="outline"
                            size="sm"
                            @click="
                                form.deliverables.push({
                                    label: '',
                                    url: '',
                                    done: false,
                                })
                            "
                            ><Plus /> Add</Button
                        >
                        <Button
                            size="sm"
                            :disabled="form.processing || !form.isDirty"
                            @click="save"
                        >
                            <Loader2
                                v-if="form.processing"
                                class="animate-spin"
                            />
                            Save changes
                        </Button>
                    </div>
                </section>

                <!-- Conversation -->
                <section class="space-y-3 rounded-xl border bg-card p-4">
                    <h2 class="text-sm font-semibold">
                        Conversation with the client
                    </h2>
                    <p
                        v-if="!messages.length"
                        class="text-sm text-muted-foreground"
                    >
                        No messages yet. What you write here shows on the
                        client's page.
                    </p>
                    <ul v-else class="space-y-3">
                        <li
                            v-for="message in messages"
                            :key="message.id"
                            class="rounded-lg border p-3 text-sm"
                            :class="
                                message.from_client ? 'bg-muted/50' : 'ml-6'
                            "
                        >
                            <p class="text-xs text-muted-foreground">
                                <span class="font-medium text-foreground">{{
                                    message.author
                                }}</span>
                                <template v-if="message.kind === 'revision'">
                                    · asked for changes</template
                                >
                                <template v-if="message.kind === 'approval'">
                                    · approved</template
                                >
                                · {{ timeAgo(message.created_at) }}
                            </p>
                            <p class="mt-1 whitespace-pre-line">
                                {{ message.body }}
                            </p>
                        </li>
                    </ul>
                    <form
                        v-if="canEdit"
                        class="space-y-2"
                        @submit.prevent="sendReply"
                    >
                        <Textarea
                            v-model="reply.body"
                            rows="3"
                            placeholder="Reply to the client…"
                        />
                        <InputError :message="reply.errors.body" />
                        <Button
                            type="submit"
                            size="sm"
                            :disabled="reply.processing || !reply.body.trim()"
                            >Send reply</Button
                        >
                    </form>
                </section>
            </div>

            <div class="space-y-5">
                <!-- Details -->
                <section class="space-y-3 rounded-xl border bg-card p-4">
                    <h2 class="text-sm font-semibold">Details</h2>
                    <fieldset :disabled="!canEdit" class="space-y-3">
                        <label class="grid gap-1.5 text-sm font-medium">
                            Title
                            <input v-model="form.title" :class="fieldClass" />
                        </label>
                        <label class="grid gap-1.5 text-sm font-medium">
                            Property
                            <NativeSelect
                                v-model="form.property"
                                :options="properties"
                                placeholder="No property yet"
                                :disabled="!canEdit"
                            />
                        </label>
                        <label class="grid gap-1.5 text-sm font-medium">
                            Assigned to
                            <NativeSelect
                                v-model="form.assignee_id"
                                :options="members"
                                placeholder="Unassigned"
                                :disabled="!canEdit"
                            />
                        </label>
                        <label class="grid gap-1.5 text-sm font-medium">
                            Due date
                            <input
                                v-model="form.due_date"
                                type="date"
                                :class="fieldClass"
                            />
                        </label>
                        <label class="grid gap-1.5 text-sm font-medium">
                            Private notes
                            <Textarea
                                v-model="form.notes"
                                rows="4"
                                placeholder="Only your team sees these."
                            />
                        </label>
                    </fieldset>
                    <Button
                        v-if="canEdit"
                        size="sm"
                        :disabled="form.processing || !form.isDirty"
                        @click="save"
                    >
                        <Loader2 v-if="form.processing" class="animate-spin" />
                        Save changes
                    </Button>
                </section>

                <!-- Portal -->
                <section
                    class="space-y-2 rounded-xl border bg-card p-4 text-sm"
                >
                    <h2 class="font-semibold">Client page</h2>
                    <template v-if="client.portal_url">
                        <p class="text-xs text-muted-foreground">
                            {{
                                client.portal_viewed_at
                                    ? `Last opened ${timeAgo(client.portal_viewed_at)}`
                                    : 'Not opened yet'
                            }}
                        </p>
                        <div class="flex gap-2">
                            <Button
                                size="sm"
                                variant="outline"
                                @click="copyPortal"
                            >
                                <CheckCircle2 v-if="copied" />
                                <Copy v-else />
                                {{ copied ? 'Copied' : 'Copy link' }}
                            </Button>
                            <Button size="sm" variant="outline" as-child
                                ><a
                                    :href="client.portal_url"
                                    target="_blank"
                                    rel="noopener"
                                    ><Eye /> Open</a
                                ></Button
                            >
                        </div>
                    </template>
                    <p v-else class="text-muted-foreground">
                        Switched off. Turn it on from the
                        <Link
                            :href="clientRoutes.show(client.id)"
                            class="font-medium text-primary hover:underline"
                            >client's page</Link
                        >, or request approval.
                    </p>
                </section>
            </div>
        </div>

        <Dialog v-model:open="reviewOpen">
            <DialogContent>
                <DialogHeader>
                    <DialogTitle>Ask for approval</DialogTitle>
                    <DialogDescription>
                        {{ client.name }} opens their page, previews the tour
                        and approves it or asks for changes.
                    </DialogDescription>
                </DialogHeader>
                <p v-if="!canReview" class="text-sm text-muted-foreground">
                    Choose a property with a tour that has at least one scene
                    first.
                </p>
                <template v-else>
                    <Textarea
                        v-model="review.message"
                        rows="4"
                        :disabled="!client.email"
                        placeholder="A short note (optional). We'll add a “Review your tour” button."
                    />
                    <p
                        v-if="!client.email"
                        class="text-xs text-muted-foreground"
                    >
                        Add an email address to the client to send it from
                        Tourverse.
                    </p>
                    <InputError :message="review.errors.via" />
                    <Button
                        :disabled="review.processing || !client.email"
                        @click="sendReview('email')"
                    >
                        <Loader2
                            v-if="review.processing"
                            class="animate-spin"
                        />
                        <Mail v-else />
                        Email {{ client.email ?? 'the client' }}
                    </Button>
                    <Button
                        variant="outline"
                        :disabled="review.processing"
                        @click="sendReview('link')"
                        ><Send /> I'll share the link myself</Button
                    >
                    <div
                        v-if="
                            project.status === 'client_review' &&
                            client.portal_url
                        "
                        class="flex gap-2"
                    >
                        <input
                            :value="client.portal_url"
                            readonly
                            aria-label="Client page link"
                            :class="[fieldClass, 'text-xs']"
                            @focus="
                                ($event.target as HTMLInputElement).select()
                            "
                        />
                        <Button variant="outline" @click="copyPortal"
                            ><Copy /> {{ copied ? 'Copied' : 'Copy' }}</Button
                        >
                    </div>
                </template>
            </DialogContent>
        </Dialog>
    </div>
</template>
