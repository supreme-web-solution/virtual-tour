<script setup lang="ts">
import type { HostingRow, InvoiceRow } from '@/components/billing/types';
import { Head, useForm } from '@inertiajs/vue3';
import {
    Check,
    CheckCircle2,
    Code2,
    Copy,
    Download,
    ExternalLink,
    Eye,
    Loader2,
    Mail,
    Phone,
} from '@lucide/vue';
import { computed, ref } from 'vue';
import InputError from '@/components/InputError.vue';
import type {
    ProjectMessage,
    ProjectStatus,
} from '@/components/projects/status';
import type { ProposalAgency } from '@/components/proposals/types';
import { timeAgo, formatDate, formatMoney } from '@/lib/format';
import portalRoutes from '@/routes/portal';

/**
 * A client's private page, in the agency's branding: project progress, tour
 * previews and published tours, approval, messages and new requests.
 */
type Tour = {
    id: string;
    title: string;
    live: boolean;
    url: string;
    embed_url: string | null;
};

type Project = {
    id: string;
    title: string;
    status: ProjectStatus;
    status_label: string;
    due_date: string | null;
    approved_at: string | null;
    can_review: boolean;
    deliverables: { label: string; done: boolean; url: string | null }[];
    tours: Tour[];
    messages: ProjectMessage[];
};

const props = defineProps<{
    agency: ProposalAgency;
    client: { name: string; contact_name: string | null };
    projects: Project[];
    tours: Tour[];
    invoices: InvoiceRow[];
    hosting: HostingRow[];
    token: string;
    preview: boolean;
}>();

const accent = computed(() =>
    props.agency.color && /^#[0-9a-f]{6}$/i.test(props.agency.color)
        ? props.agency.color
        : '#0f766e',
);

const inputClass =
    'w-full rounded-md border border-slate-300 bg-white px-3 py-2 text-sm text-slate-900 outline-none focus-visible:border-[var(--accent)] focus-visible:ring-2 focus-visible:ring-[var(--accent)]/30 disabled:opacity-60';
const primaryClass =
    'inline-flex items-center justify-center gap-1.5 rounded-md bg-[var(--accent)] px-4 py-2 text-sm font-medium text-white hover:opacity-90 disabled:opacity-50';
const secondaryClass =
    'inline-flex items-center justify-center gap-1.5 rounded-md border border-slate-300 bg-white px-3 py-2 text-sm font-medium text-slate-700 hover:bg-slate-50 disabled:opacity-50';

// One approval, change request and message form, pointed at a project.
const active = ref<{ id: string; mode: 'approve' | 'changes' } | null>(null);
const approval = useForm({ name: props.client.contact_name ?? '' });
const changes = useForm({ body: '' });
const message = useForm({ body: '' });
const writingTo = ref<string | null>(null);

function approve(project: Project): void {
    approval.post(portalRoutes.approve.url([props.token, project.id]), {
        preserveScroll: true,
        onSuccess: () => (active.value = null),
    });
}

function requestChanges(project: Project): void {
    changes.post(portalRoutes.changes.url([props.token, project.id]), {
        preserveScroll: true,
        onSuccess: () => {
            active.value = null;
            changes.reset();
        },
    });
}

function send(project: Project): void {
    message.post(portalRoutes.messages.url([props.token, project.id]), {
        preserveScroll: true,
        onSuccess: () => {
            message.reset();
            writingTo.value = null;
        },
    });
}

function write(project: Project): void {
    message.reset();
    message.clearErrors();
    writingTo.value = project.id;
}

const request = useForm({ name: props.client.contact_name ?? '', details: '' });
const requested = ref(false);

function sendRequest(): void {
    request.post(portalRoutes.requests.url(props.token), {
        preserveScroll: true,
        onSuccess: () => {
            requested.value = true;
            request.reset('details');
        },
    });
}

const copied = ref<string | null>(null);

async function copyEmbed(tour: Tour): Promise<void> {
    await navigator.clipboard.writeText(
        `<iframe src="${tour.embed_url}" width="100%" height="600" style="border:0" allowfullscreen allow="fullscreen; gyroscope; accelerometer"></iframe>`,
    );
    copied.value = tour.id;
    setTimeout(() => (copied.value = null), 2000);
}

function day(value: string): string {
    return new Date(
        value.length === 10 ? `${value}T12:00:00` : value,
    ).toLocaleDateString(undefined, {
        day: 'numeric',
        month: 'long',
        year: 'numeric',
    });
}
</script>

<template>
    <Head :title="`${client.name} · ${agency.name}`">
        <meta name="robots" content="noindex, nofollow" />
    </Head>

    <main
        class="min-h-svh bg-slate-100 pb-12 text-slate-700"
        :style="{ '--accent': accent }"
    >
        <div class="h-1.5 bg-[var(--accent)]" />
        <header class="border-b border-slate-200 bg-white">
            <div
                class="mx-auto flex max-w-4xl flex-wrap items-center justify-between gap-3 px-4 py-4"
            >
                <img
                    v-if="agency.logo_url"
                    :src="agency.logo_url"
                    :alt="agency.name"
                    class="h-10 w-auto max-w-40 object-contain"
                />
                <span
                    v-else
                    class="text-lg font-semibold text-[var(--accent)]"
                    >{{ agency.name }}</span
                >
                <p class="text-sm text-slate-500">{{ client.name }}</p>
            </div>
        </header>

        <div class="mx-auto max-w-4xl space-y-5 px-4 pt-6">
            <p
                v-if="preview"
                class="inline-block rounded-full bg-amber-100 px-3 py-1 text-xs font-medium text-amber-800"
            >
                Preview of what your client sees. Actions are switched off.
            </p>

            <h1 class="text-2xl font-semibold text-slate-900">
                Hello{{ client.contact_name ? `, ${client.contact_name}` : '' }}
            </h1>

            <p
                v-if="!projects.length && !tours.length"
                class="rounded-xl bg-white p-6 text-sm ring-1 ring-slate-200"
            >
                Nothing to show yet. Your projects and tours from
                {{ agency.name }} will appear here.
            </p>

            <!-- Projects -->
            <section
                v-for="project in projects"
                :key="project.id"
                class="space-y-4 rounded-xl bg-white p-5 shadow-sm ring-1 ring-slate-200"
            >
                <div class="flex flex-wrap items-start justify-between gap-2">
                    <div>
                        <h2 class="text-lg font-semibold text-slate-900">
                            {{ project.title }}
                        </h2>
                        <p
                            v-if="project.due_date"
                            class="text-sm text-slate-500"
                        >
                            Due {{ day(project.due_date) }}
                        </p>
                    </div>
                    <span
                        class="rounded-full bg-[var(--accent)]/10 px-3 py-1 text-xs font-semibold text-[var(--accent)]"
                        >{{
                            project.approved_at &&
                            project.status === 'client_review'
                                ? 'Approved by you'
                                : project.status_label
                        }}</span
                    >
                </div>

                <ul v-if="project.tours.length" class="space-y-2">
                    <li
                        v-for="tour in project.tours"
                        :key="tour.id"
                        class="flex flex-wrap items-center justify-between gap-2 rounded-lg border border-slate-200 p-3"
                    >
                        <p class="text-sm font-medium text-slate-900">
                            {{ tour.title }}
                            <span class="font-normal text-slate-500">{{
                                tour.live ? '· live' : '· preview'
                            }}</span>
                        </p>
                        <div class="flex gap-2">
                            <button
                                v-if="tour.embed_url"
                                type="button"
                                :class="secondaryClass"
                                @click="copyEmbed(tour)"
                            >
                                <Check
                                    v-if="copied === tour.id"
                                    class="size-4"
                                />
                                <Code2 v-else class="size-4" />
                                {{
                                    copied === tour.id ? 'Copied' : 'Embed code'
                                }}
                            </button>
                            <a
                                :href="tour.url"
                                target="_blank"
                                rel="noopener"
                                :class="primaryClass"
                            >
                                <ExternalLink v-if="tour.live" class="size-4" />
                                <Eye v-else class="size-4" />
                                {{ tour.live ? 'Open' : 'Preview' }}
                            </a>
                        </div>
                    </li>
                </ul>

                <!-- Approval -->
                <div
                    v-if="project.can_review"
                    class="space-y-3 rounded-lg border border-[var(--accent)]/30 bg-[var(--accent)]/5 p-4"
                >
                    <p class="text-sm font-medium text-slate-900">
                        Are you happy with it?
                    </p>
                    <div
                        v-if="active?.id !== project.id"
                        class="flex flex-wrap gap-2"
                    >
                        <button
                            type="button"
                            :class="primaryClass"
                            :disabled="preview"
                            @click="
                                active = { id: project.id, mode: 'approve' }
                            "
                        >
                            <CheckCircle2 class="size-4" /> Approve
                        </button>
                        <button
                            type="button"
                            :class="secondaryClass"
                            :disabled="preview"
                            @click="
                                active = { id: project.id, mode: 'changes' }
                            "
                        >
                            Ask for changes
                        </button>
                    </div>

                    <form
                        v-else-if="active.mode === 'approve'"
                        class="space-y-2"
                        @submit.prevent="approve(project)"
                    >
                        <label class="grid gap-1 text-sm">
                            Your name, to confirm you approve
                            <input
                                v-model="approval.name"
                                :class="inputClass"
                                autocomplete="name"
                            />
                        </label>
                        <InputError :message="approval.errors.name" />
                        <div class="flex gap-2">
                            <button
                                type="submit"
                                :class="primaryClass"
                                :disabled="
                                    approval.processing || !approval.name.trim()
                                "
                            >
                                <Loader2
                                    v-if="approval.processing"
                                    class="size-4 animate-spin"
                                />
                                Confirm approval
                            </button>
                            <button
                                type="button"
                                :class="secondaryClass"
                                @click="active = null"
                            >
                                Back
                            </button>
                        </div>
                    </form>

                    <form
                        v-else
                        class="space-y-2"
                        @submit.prevent="requestChanges(project)"
                    >
                        <label class="grid gap-1 text-sm">
                            What should we change?
                            <textarea
                                v-model="changes.body"
                                rows="4"
                                :class="inputClass"
                            />
                        </label>
                        <InputError :message="changes.errors.body" />
                        <div class="flex gap-2">
                            <button
                                type="submit"
                                :class="primaryClass"
                                :disabled="
                                    changes.processing || !changes.body.trim()
                                "
                            >
                                Send
                            </button>
                            <button
                                type="button"
                                :class="secondaryClass"
                                @click="active = null"
                            >
                                Back
                            </button>
                        </div>
                    </form>
                </div>

                <div v-if="project.deliverables.length">
                    <h3
                        class="text-xs font-semibold tracking-wide text-slate-500 uppercase"
                    >
                        What you get
                    </h3>
                    <ul class="mt-2 space-y-1.5">
                        <li
                            v-for="(item, index) in project.deliverables"
                            :key="index"
                            class="flex items-center gap-2 text-sm"
                        >
                            <CheckCircle2
                                class="size-4 shrink-0"
                                :class="
                                    item.done
                                        ? 'text-emerald-500'
                                        : 'text-slate-300'
                                "
                            />
                            <span class="min-w-0 flex-1">{{ item.label }}</span>
                            <a
                                v-if="item.url"
                                :href="item.url"
                                target="_blank"
                                rel="noopener"
                                class="inline-flex items-center gap-1 font-medium text-[var(--accent)] hover:underline"
                                ><Download class="size-4" /> Download</a
                            >
                        </li>
                    </ul>
                </div>

                <!-- Messages -->
                <div class="space-y-2 border-t border-slate-100 pt-3">
                    <div
                        v-for="entry in project.messages"
                        :key="entry.id"
                        class="rounded-lg p-3 text-sm"
                        :class="
                            entry.from_client
                                ? 'ml-6 bg-slate-100'
                                : 'bg-[var(--accent)]/5'
                        "
                    >
                        <p class="text-xs text-slate-500">
                            <span class="font-medium text-slate-700">{{
                                entry.author
                            }}</span>
                            · {{ timeAgo(entry.created_at) }}
                        </p>
                        <p class="mt-1 whitespace-pre-line">{{ entry.body }}</p>
                    </div>

                    <form
                        v-if="writingTo === project.id"
                        class="space-y-2"
                        @submit.prevent="send(project)"
                    >
                        <textarea
                            v-model="message.body"
                            rows="3"
                            aria-label="Your message"
                            :class="inputClass"
                        />
                        <InputError :message="message.errors.body" />
                        <button
                            type="submit"
                            :class="primaryClass"
                            :disabled="
                                preview ||
                                message.processing ||
                                !message.body.trim()
                            "
                        >
                            Send message
                        </button>
                    </form>
                    <button
                        v-else
                        type="button"
                        class="text-sm font-medium text-[var(--accent)] hover:underline disabled:opacity-50"
                        :disabled="preview"
                        @click="write(project)"
                    >
                        Send a message
                    </button>
                </div>
            </section>

            <!-- All published tours -->
            <section
                v-if="tours.length"
                class="space-y-3 rounded-xl bg-white p-5 shadow-sm ring-1 ring-slate-200"
            >
                <h2 class="text-lg font-semibold text-slate-900">Your tours</h2>
                <ul class="divide-y divide-slate-100">
                    <li
                        v-for="tour in tours"
                        :key="tour.id"
                        class="flex flex-wrap items-center justify-between gap-2 py-2.5 text-sm"
                    >
                        <span class="font-medium text-slate-900">{{
                            tour.title
                        }}</span>
                        <span class="flex gap-2">
                            <button
                                type="button"
                                :class="secondaryClass"
                                @click="copyEmbed(tour)"
                            >
                                <Check
                                    v-if="copied === tour.id"
                                    class="size-4"
                                />
                                <Copy v-else class="size-4" />
                                Embed code
                            </button>
                            <a
                                :href="tour.url"
                                target="_blank"
                                rel="noopener"
                                :class="secondaryClass"
                                ><ExternalLink class="size-4" /> Open</a
                            >
                        </span>
                    </li>
                </ul>
            </section>

            <section
                v-if="invoices.length || hosting.length"
                class="space-y-3 rounded-xl bg-white p-5 shadow-sm ring-1 ring-slate-200"
            >
                <h2 class="text-lg font-semibold text-slate-900">Payments</h2>
                <p v-for="item in hosting" :key="item.id" class="text-sm">
                    {{ item.name }}:
                    {{ formatMoney(item.price_cents, item.currency) }} every
                    {{ item.billing === 'yearly' ? 'year' : 'month' }}, next due
                    {{ formatDate(item.next_renewal_on) }}
                    <strong v-if="item.status === 'suspended'"
                        >(paused until paid)</strong
                    >
                </p>
                <ul class="divide-y divide-slate-100">
                    <li
                        v-for="invoice in invoices"
                        :key="invoice.id"
                        class="flex flex-wrap items-center justify-between gap-2 py-2.5 text-sm"
                    >
                        <span
                            >{{ invoice.number }} ·
                            {{
                                formatMoney(
                                    invoice.total_cents,
                                    invoice.currency,
                                )
                            }}
                            ·
                            {{
                                invoice.status === 'paid'
                                    ? 'paid'
                                    : `due ${formatDate(invoice.due_on)}`
                            }}</span
                        >
                        <a
                            :href="invoice.url"
                            :class="
                                invoice.status === 'paid'
                                    ? secondaryClass
                                    : primaryClass
                            "
                            >{{
                                invoice.status === 'paid'
                                    ? 'Receipt'
                                    : 'View and pay'
                            }}</a
                        >
                    </li>
                </ul>
            </section>

            <!-- New request -->
            <section
                class="space-y-3 rounded-xl bg-white p-5 shadow-sm ring-1 ring-slate-200"
            >
                <h2 class="text-lg font-semibold text-slate-900">
                    Need something else?
                </h2>
                <p v-if="requested" class="flex items-center gap-2 text-sm">
                    <CheckCircle2 class="size-5 text-emerald-500" />
                    Sent. {{ agency.name }} will be in touch.
                </p>
                <form v-else class="space-y-3" @submit.prevent="sendRequest">
                    <label class="grid gap-1 text-sm font-medium">
                        Your name
                        <input
                            v-model="request.name"
                            :class="inputClass"
                            autocomplete="name"
                        />
                        <InputError :message="request.errors.name" />
                    </label>
                    <label class="grid gap-1 text-sm font-medium">
                        What would you like?
                        <textarea
                            v-model="request.details"
                            rows="3"
                            placeholder="e.g. A tour of our new event hall next month."
                            :class="inputClass"
                        />
                        <InputError :message="request.errors.details" />
                    </label>
                    <button
                        type="submit"
                        :class="primaryClass"
                        :disabled="
                            preview ||
                            request.processing ||
                            !request.name.trim() ||
                            !request.details.trim()
                        "
                    >
                        <Loader2
                            v-if="request.processing"
                            class="size-4 animate-spin"
                        />
                        Send request
                    </button>
                </form>
            </section>

            <footer
                class="flex flex-wrap items-center justify-center gap-x-4 gap-y-1 text-sm text-slate-500"
            >
                <span>{{ agency.name }}</span>
                <a
                    v-if="agency.email"
                    :href="`mailto:${agency.email}`"
                    class="inline-flex items-center gap-1 hover:underline"
                    ><Mail class="size-4" /> {{ agency.email }}</a
                >
                <a
                    v-if="agency.phone"
                    :href="`tel:${agency.phone}`"
                    class="inline-flex items-center gap-1 hover:underline"
                    ><Phone class="size-4" /> {{ agency.phone }}</a
                >
            </footer>
        </div>
    </main>
</template>
