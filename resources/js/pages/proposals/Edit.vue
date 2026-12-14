<script setup lang="ts">
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import {
    ArrowLeft,
    CheckCircle2,
    Copy,
    Download,
    Eye,
    Loader2,
    Mail,
    Plus,
    Save,
    Send,
    Sparkles,
    Trash2,
    XCircle,
} from '@lucide/vue';
import { computed, ref } from 'vue';
import InputError from '@/components/InputError.vue';
import NativeSelect from '@/components/NativeSelect.vue';
import ProposalDocument from '@/components/proposals/ProposalDocument.vue';
import type {
    ProposalAgency,
    ProposalContent,
    ProposalDocumentData,
    ProposalItem,
    ProposalStatus,
} from '@/components/proposals/types';
import { statusClasses, statusLabels } from '@/components/proposals/types';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Textarea } from '@/components/ui/textarea';
import { formatMoney, timeAgo } from '@/lib/format';
import clientRoutes from '@/routes/clients';
import proposalRoutes from '@/routes/proposals';
import prospectRoutes from '@/routes/prospects';
import type { Option } from '@/types';

type Proposal = ProposalDocumentData & {
    id: string;
    recipient_email: string | null;
    package: string | null;
    status: ProposalStatus;
    public_url: string;
    sent_at: string | null;
    first_viewed_at: string | null;
    last_viewed_at: string | null;
    view_count: number;
    responded_at: string | null;
    accepted_by: string | null;
    decline_reason: string | null;
    for: { type: 'prospect' | 'client'; id: string; name: string } | null;
};

const props = defineProps<{
    proposal: Proposal;
    agency: ProposalAgency;
    packages: Option[];
    ai: { available: boolean; cost: number; credits: number };
    canEdit: boolean;
}>();

const answered = computed(() =>
    ['accepted', 'declined'].includes(props.proposal.status),
);
const editable = computed(() => props.canEdit && !answered.value);

const fieldClass =
    'w-full rounded-md border border-input bg-card px-3 py-2 text-sm shadow-xs outline-none focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50 disabled:opacity-60 dark:bg-input/30';

// Prices are edited in whole currency units and saved in cents.
type EditableItem = { name: string; description: string; price: string };

function toEditable(item: ProposalItem): EditableItem {
    return {
        name: item.name,
        description: item.description ?? '',
        price: String(item.price_cents / 100),
    };
}

function toCents(price: string): number {
    const value = Number.parseFloat(price.replace(/,/g, ''));

    return Number.isFinite(value) ? Math.max(0, Math.round(value * 100)) : 0;
}

const form = useForm({
    title: props.proposal.title,
    recipient_name: props.proposal.recipient_name ?? '',
    recipient_email: props.proposal.recipient_email ?? '',
    valid_until: props.proposal.valid_until ?? '',
    currency: props.proposal.currency,
    overview: props.proposal.content.overview,
    solution: props.proposal.content.solution,
    scope: props.proposal.content.scope.join('\n'),
    deliverables: props.proposal.content.deliverables.join('\n'),
    timeline: props.proposal.content.timeline,
    payment_terms: props.proposal.content.payment_terms,
    terms: props.proposal.content.terms,
    items: props.proposal.items.map(toEditable),
});

function lines(text: string): string[] {
    return text
        .split('\n')
        .map((line) => line.replace(/^\s*[-•*]\s*/, '').trim())
        .filter(Boolean);
}

const content = computed<ProposalContent>(() => ({
    overview: form.overview,
    solution: form.solution,
    scope: lines(form.scope),
    deliverables: lines(form.deliverables),
    timeline: form.timeline,
    payment_terms: form.payment_terms,
    terms: form.terms,
}));

const items = computed<ProposalItem[]>(() =>
    form.items.map((item) => ({
        name: item.name,
        description: item.description.trim() || null,
        price_cents: toCents(item.price),
    })),
);

const preview = computed<ProposalDocumentData>(() => ({
    ...props.proposal,
    title: form.title,
    recipient_name: form.recipient_name || null,
    valid_until: form.valid_until || null,
    currency: form.currency,
    content: content.value,
    items: items.value,
    total_cents: items.value.reduce((sum, item) => sum + item.price_cents, 0),
}));

function save(onSaved?: () => void): void {
    form.transform(() => ({
        title: form.title,
        recipient_name: form.recipient_name || null,
        recipient_email: form.recipient_email || null,
        valid_until: form.valid_until || null,
        currency: form.currency,
        content: content.value,
        items: items.value,
    })).put(proposalRoutes.update.url(props.proposal.id), {
        preserveScroll: true,
        onSuccess: () => {
            form.defaults();
            onSaved?.();
        },
    });
}

function addItem(): void {
    form.items.push({ name: '', description: '', price: '0' });
}

function removeItem(index: number): void {
    form.items.splice(index, 1);
}

// Package: replaces the price, scope and timeline.
const applyingPackage = ref(false);

function applyPackage(value: string): void {
    if (
        !value ||
        !confirm(
            'Replace the price, scope, deliverables and timeline with this package?',
        )
    ) {
        return;
    }

    applyingPackage.value = true;
    router.post(
        proposalRoutes.package.url(props.proposal.id),
        { package: value },
        {
            preserveScroll: true,
            onSuccess: (page) => {
                const fresh = (page.props as unknown as { proposal: Proposal })
                    .proposal;
                form.solution = fresh.content.solution;
                form.scope = fresh.content.scope.join('\n');
                form.deliverables = fresh.content.deliverables.join('\n');
                form.timeline = fresh.content.timeline;
                form.currency = fresh.currency;
                form.items = fresh.items.map(toEditable);
                form.defaults();
            },
            onFinish: () => (applyingPackage.value = false),
        },
    );
}

// AI writing
const aiOpen = ref(false);
const writer = useForm({ extra: '' });
const canAfford = computed(() => props.ai.credits >= props.ai.cost);

function write(): void {
    writer.post(proposalRoutes.write.url(props.proposal.id), {
        preserveScroll: true,
        onSuccess: (page) => {
            const draft = (
                page.flash as { proposalDraft?: ProposalContent } | undefined
            )?.proposalDraft;

            if (draft) {
                form.overview = draft.overview;
                form.solution = draft.solution;
                form.scope = draft.scope.join('\n');
                form.deliverables = draft.deliverables.join('\n');
                form.timeline = draft.timeline;
                form.payment_terms = draft.payment_terms;
                form.terms = draft.terms;
                aiOpen.value = false;
            }
        },
    });
}

// Sending
const sendOpen = ref(false);
const sender = useForm({ via: 'email', message: '' });
const copied = ref(false);

function openSend(): void {
    if (form.isDirty) {
        save(() => (sendOpen.value = true));

        return;
    }

    sendOpen.value = true;
}

function sendEmail(): void {
    sender.via = 'email';
    sender.post(proposalRoutes.send.url(props.proposal.id), {
        preserveScroll: true,
        onSuccess: () => {
            sendOpen.value = false;
            sender.reset();
        },
    });
}

async function copyLink(): Promise<void> {
    await navigator.clipboard.writeText(props.proposal.public_url);
    copied.value = true;
    setTimeout(() => (copied.value = false), 2000);
    router.post(
        proposalRoutes.send.url(props.proposal.id),
        { via: 'link' },
        { preserveScroll: true },
    );
}

function destroy(): void {
    if (confirm('Delete this proposal? The link will stop working.')) {
        router.delete(proposalRoutes.destroy.url(props.proposal.id));
    }
}

const forLink = computed(() => {
    const target = props.proposal.for;

    if (!target) {
        return null;
    }

    return target.type === 'client'
        ? clientRoutes.show(target.id)
        : prospectRoutes.show(target.id);
});
</script>

<template>
    <Head :title="proposal.title" />

    <div class="flex flex-col gap-5 p-4 sm:p-6">
        <!-- Header -->
        <div class="flex flex-wrap items-start justify-between gap-3">
            <div class="min-w-0 space-y-1">
                <Link
                    :href="proposalRoutes.index()"
                    class="inline-flex items-center gap-1 text-sm text-muted-foreground hover:text-foreground"
                    ><ArrowLeft class="size-4" /> Proposals</Link
                >
                <h1 class="truncate text-xl font-semibold">
                    {{ form.title || 'Untitled proposal' }}
                </h1>
                <p
                    class="flex flex-wrap items-center gap-x-2 gap-y-1 text-sm text-muted-foreground"
                >
                    <span
                        class="rounded-full px-2 py-0.5 text-xs font-medium"
                        :class="statusClasses[proposal.status]"
                        >{{ statusLabels[proposal.status] }}</span
                    >
                    <template v-if="proposal.for && forLink">
                        for
                        <Link
                            :href="forLink"
                            class="font-medium text-foreground hover:underline"
                            >{{ proposal.for.name }}</Link
                        >
                    </template>
                    <span v-if="proposal.sent_at"
                        >· sent {{ timeAgo(proposal.sent_at) }}</span
                    >
                    <span
                        v-if="proposal.view_count"
                        class="inline-flex items-center gap-1"
                        >· <Eye class="size-3.5" /> opened
                        {{ proposal.view_count }}×, last
                        {{ timeAgo(proposal.last_viewed_at) }}</span
                    >
                    <span v-else-if="proposal.sent_at">· not opened yet</span>
                </p>
            </div>

            <div class="flex flex-wrap items-center gap-2">
                <Button variant="outline" as-child>
                    <a :href="proposalRoutes.pdf.url(proposal.id)" download
                        ><Download /> PDF</a
                    >
                </Button>
                <Button v-if="canEdit" variant="outline" as-child>
                    <a
                        :href="proposal.public_url"
                        target="_blank"
                        rel="noopener"
                        ><Eye /> Preview</a
                    >
                </Button>
                <template v-if="editable">
                    <Button
                        variant="outline"
                        :disabled="form.processing || !form.isDirty"
                        @click="save()"
                    >
                        <Loader2 v-if="form.processing" class="animate-spin" />
                        <Save v-else />
                        Save
                    </Button>
                    <Button
                        :disabled="
                            proposal.status === 'expired' && !form.isDirty
                        "
                        @click="openSend"
                    >
                        <Send />
                        {{
                            proposal.status === 'draft' ? 'Send' : 'Send again'
                        }}
                    </Button>
                </template>
                <Button
                    v-if="canEdit"
                    variant="ghost"
                    size="icon"
                    aria-label="Delete proposal"
                    @click="destroy"
                    ><Trash2
                /></Button>
            </div>
        </div>

        <!-- Answer -->
        <div
            v-if="proposal.status === 'accepted'"
            class="flex gap-3 rounded-xl border border-emerald-500/30 bg-emerald-500/5 p-4 text-sm"
        >
            <CheckCircle2 class="size-5 shrink-0 text-emerald-500" />
            <p>
                <span class="font-medium"
                    >Accepted by {{ proposal.accepted_by }}</span
                >
                {{ timeAgo(proposal.responded_at) }}.
                <template v-if="proposal.for?.type === 'client'"
                    >{{ proposal.for.name }} is now a client.</template
                >
            </p>
        </div>
        <div
            v-else-if="proposal.status === 'declined'"
            class="flex gap-3 rounded-xl border border-rose-500/30 bg-rose-500/5 p-4 text-sm"
        >
            <XCircle class="size-5 shrink-0 text-rose-500" />
            <p>
                <span class="font-medium">Declined</span>
                {{ timeAgo(proposal.responded_at) }}.
                <template v-if="proposal.decline_reason"
                    >“{{ proposal.decline_reason }}”</template
                >
            </p>
        </div>
        <p
            v-else-if="proposal.status === 'expired'"
            class="rounded-xl border border-amber-500/30 bg-amber-500/5 p-4 text-sm"
        >
            This proposal has expired, so it can no longer be accepted. Set a
            new “valid until” date and send it again.
        </p>

        <div
            class="grid items-start gap-6 xl:grid-cols-[minmax(0,28rem)_minmax(0,1fr)]"
        >
            <!-- Editor -->
            <fieldset :disabled="!editable" class="min-w-0 space-y-5">
                <section class="space-y-3 rounded-xl border bg-card p-4">
                    <label class="grid gap-1.5 text-sm font-medium">
                        Title
                        <input v-model="form.title" :class="fieldClass" />
                        <InputError :message="form.errors.title" />
                    </label>
                    <div class="grid gap-3 sm:grid-cols-2">
                        <label class="grid gap-1.5 text-sm font-medium">
                            Recipient
                            <input
                                v-model="form.recipient_name"
                                placeholder="Contact name"
                                :class="fieldClass"
                            />
                        </label>
                        <label class="grid gap-1.5 text-sm font-medium">
                            Email
                            <input
                                v-model="form.recipient_email"
                                type="email"
                                placeholder="name@business.com"
                                :class="fieldClass"
                            />
                            <InputError
                                :message="form.errors.recipient_email"
                            />
                        </label>
                    </div>
                    <label class="grid gap-1.5 text-sm font-medium">
                        Valid until
                        <input
                            v-model="form.valid_until"
                            type="date"
                            :class="fieldClass"
                        />
                        <InputError :message="form.errors.valid_until" />
                    </label>
                </section>

                <section class="space-y-3 rounded-xl border bg-card p-4">
                    <div class="flex items-center justify-between gap-2">
                        <h2 class="text-sm font-semibold">Price</h2>
                        <NativeSelect
                            v-if="packages.length && editable"
                            :model-value="''"
                            :options="packages"
                            placeholder="Fill from a package…"
                            :disabled="applyingPackage"
                            class="w-52"
                            aria-label="Fill from a package"
                            @update:model-value="applyPackage(String($event))"
                        />
                    </div>
                    <div
                        v-for="(item, index) in form.items"
                        :key="index"
                        class="space-y-2 rounded-lg border p-3"
                    >
                        <div class="flex gap-2">
                            <input
                                v-model="item.name"
                                placeholder="Item"
                                aria-label="Item name"
                                :class="fieldClass"
                            />
                            <input
                                v-model="item.price"
                                inputmode="decimal"
                                aria-label="Price"
                                :class="[
                                    fieldClass,
                                    'w-32 text-right tabular-nums',
                                ]"
                            />
                            <Button
                                v-if="editable"
                                variant="ghost"
                                size="icon"
                                aria-label="Remove item"
                                @click="removeItem(index)"
                                ><Trash2
                            /></Button>
                        </div>
                        <input
                            v-model="item.description"
                            placeholder="Short description (optional)"
                            aria-label="Item description"
                            :class="[fieldClass, 'text-xs']"
                        />
                        <InputError
                            :message="
                                form.errors[
                                    `items.${index}.name` as keyof typeof form.errors
                                ]
                            "
                        />
                    </div>
                    <InputError :message="form.errors.items" />
                    <div class="flex items-center justify-between gap-2">
                        <Button
                            v-if="editable"
                            variant="outline"
                            size="sm"
                            @click="addItem"
                            ><Plus /> Add item</Button
                        >
                        <p class="ml-auto text-sm">
                            Total
                            <span class="font-semibold tabular-nums">{{
                                formatMoney(preview.total_cents, form.currency)
                            }}</span>
                        </p>
                    </div>
                </section>

                <section class="space-y-3 rounded-xl border bg-card p-4">
                    <div class="flex items-center justify-between gap-2">
                        <h2 class="text-sm font-semibold">Proposal text</h2>
                        <Button
                            v-if="editable"
                            size="sm"
                            variant="outline"
                            :disabled="!ai.available"
                            @click="aiOpen = true"
                            ><Sparkles /> Write with AI</Button
                        >
                    </div>
                    <p
                        v-if="editable && !ai.available"
                        class="text-xs text-muted-foreground"
                    >
                        AI writing isn't set up on this server.
                    </p>
                    <label class="grid gap-1.5 text-sm font-medium">
                        Overview
                        <Textarea v-model="form.overview" rows="4" />
                    </label>
                    <label class="grid gap-1.5 text-sm font-medium">
                        Our recommendation
                        <Textarea v-model="form.solution" rows="4" />
                    </label>
                    <label class="grid gap-1.5 text-sm font-medium">
                        Scope of work
                        <Textarea
                            v-model="form.scope"
                            rows="5"
                            placeholder="One point per line"
                        />
                    </label>
                    <label class="grid gap-1.5 text-sm font-medium">
                        What they get
                        <Textarea
                            v-model="form.deliverables"
                            rows="4"
                            placeholder="One point per line"
                        />
                    </label>
                    <label class="grid gap-1.5 text-sm font-medium">
                        Timeline
                        <Textarea v-model="form.timeline" rows="2" />
                    </label>
                    <label class="grid gap-1.5 text-sm font-medium">
                        Payment terms
                        <Textarea v-model="form.payment_terms" rows="2" />
                    </label>
                    <label class="grid gap-1.5 text-sm font-medium">
                        Terms
                        <Textarea v-model="form.terms" rows="4" />
                    </label>
                    <InputError
                        :message="
                            (form.errors as Record<string, string>).content
                        "
                    />
                </section>
            </fieldset>

            <!-- Live preview -->
            <div
                class="min-w-0 overflow-hidden rounded-xl bg-muted/40 p-3 sm:p-6 xl:sticky xl:top-4"
            >
                <ProposalDocument :proposal="preview" :agency="agency" />
            </div>
        </div>

        <!-- Write with AI -->
        <Dialog v-model:open="aiOpen">
            <DialogContent>
                <DialogHeader>
                    <DialogTitle>Write the proposal with AI</DialogTitle>
                    <DialogDescription>
                        Writes the text from the business's details and the
                        package. Prices stay as they are. Costs
                        {{ ai.cost }} credits; you have {{ ai.credits }}.
                    </DialogDescription>
                </DialogHeader>
                <label class="grid gap-1.5 text-sm font-medium">
                    Anything to mention? (optional)
                    <Textarea
                        v-model="writer.extra"
                        rows="3"
                        placeholder="e.g. They want more direct bookings and are opening a rooftop bar in March."
                    />
                </label>
                <InputError
                    :message="(writer.errors as Record<string, string>).ai"
                />
                <p
                    v-if="
                        form.overview.trim() ||
                        form.solution.trim() ||
                        form.scope.trim()
                    "
                    class="text-xs text-muted-foreground"
                >
                    This replaces the text you have now. Nothing is saved until
                    you press Save.
                </p>
                <DialogFooter>
                    <Button variant="outline" @click="aiOpen = false"
                        >Cancel</Button
                    >
                    <Button
                        :disabled="writer.processing || !canAfford"
                        @click="write"
                    >
                        <Loader2
                            v-if="writer.processing"
                            class="animate-spin"
                        />
                        <Sparkles v-else />
                        {{ canAfford ? 'Write it' : 'Not enough credits' }}
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>

        <!-- Send -->
        <Dialog v-model:open="sendOpen">
            <DialogContent>
                <DialogHeader>
                    <DialogTitle>Send the proposal</DialogTitle>
                    <DialogDescription>
                        They get a link where they can read it, download it as a
                        PDF and accept it. You'll see when they open it.
                    </DialogDescription>
                </DialogHeader>

                <div class="space-y-3 rounded-lg border p-3">
                    <p class="flex items-center gap-2 text-sm font-medium">
                        <Mail class="size-4" />
                        Email to
                        {{ form.recipient_email || 'the recipient' }}
                    </p>
                    <Textarea
                        v-model="sender.message"
                        rows="5"
                        :disabled="!form.recipient_email"
                        placeholder="A short note (optional). We'll add a “View proposal” button."
                    />
                    <p
                        v-if="!form.recipient_email"
                        class="text-xs text-muted-foreground"
                    >
                        Add the recipient's email address to send it from
                        Tourverse.
                    </p>
                    <InputError :message="sender.errors.via" />
                    <Button
                        class="w-full"
                        :disabled="sender.processing || !form.recipient_email"
                        @click="sendEmail"
                    >
                        <Loader2
                            v-if="sender.processing"
                            class="animate-spin"
                        />
                        <Send v-else />
                        Send email
                    </Button>
                </div>

                <div class="space-y-2 rounded-lg border p-3">
                    <p class="text-sm font-medium">
                        Or share the link yourself (WhatsApp, your own email)
                    </p>
                    <div class="flex gap-2">
                        <input
                            :value="proposal.public_url"
                            readonly
                            aria-label="Proposal link"
                            :class="[fieldClass, 'text-xs']"
                            @focus="
                                ($event.target as HTMLInputElement).select()
                            "
                        />
                        <Button variant="outline" @click="copyLink">
                            <CheckCircle2 v-if="copied" />
                            <Copy v-else />
                            {{ copied ? 'Copied' : 'Copy' }}
                        </Button>
                    </div>
                </div>
            </DialogContent>
        </Dialog>
    </div>
</template>
