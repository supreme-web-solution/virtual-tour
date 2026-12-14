<script setup lang="ts">
import { Head, useForm } from '@inertiajs/vue3';
import { CheckCircle2, Clock, Download, Loader2, XCircle } from '@lucide/vue';
import { computed, ref } from 'vue';
import InputError from '@/components/InputError.vue';
import ProposalDocument from '@/components/proposals/ProposalDocument.vue';
import type {
    ProposalAgency,
    ProposalDocumentData,
    ProposalStatus,
} from '@/components/proposals/types';
import { Button } from '@/components/ui/button';
import { Textarea } from '@/components/ui/textarea';
import publicRoutes from '@/routes/proposals/public';

/**
 * The proposal as the business sees it: read, save as PDF, accept or decline.
 */
const props = defineProps<{
    proposal: ProposalDocumentData & {
        status: ProposalStatus;
        accepted_by: string | null;
        responded_at: string | null;
    };
    agency: ProposalAgency;
    token: string;
    preview: boolean;
}>();

const open = computed(() => ['sent', 'viewed'].includes(props.proposal.status));
const accent = computed(() =>
    props.agency.color && /^#[0-9a-f]{6}$/i.test(props.agency.color)
        ? props.agency.color
        : '#0f766e',
);

const acceptForm = useForm({
    name: props.proposal.recipient_name ?? '',
    agree: false,
});
const declineForm = useForm({ reason: '' });
const declining = ref(false);

function accept(): void {
    acceptForm.post(publicRoutes.accept.url(props.token), {
        preserveScroll: true,
    });
}

function decline(): void {
    declineForm.post(publicRoutes.decline.url(props.token), {
        preserveScroll: true,
    });
}

function respondedOn(): string {
    return props.proposal.responded_at
        ? new Date(props.proposal.responded_at).toLocaleDateString(undefined, {
              day: 'numeric',
              month: 'long',
              year: 'numeric',
          })
        : '';
}
</script>

<template>
    <Head :title="`${proposal.title} · ${agency.name}`" />

    <main
        class="min-h-svh bg-slate-100 px-3 py-6 text-slate-700 sm:px-6 sm:py-10 print:bg-white print:p-0"
        :style="{ '--accent': accent }"
    >
        <div class="mx-auto max-w-3xl space-y-4">
            <div
                class="flex flex-wrap items-center justify-between gap-2 print:hidden"
            >
                <p
                    v-if="preview"
                    class="rounded-full bg-amber-100 px-3 py-1 text-xs font-medium text-amber-800"
                >
                    Preview: your own visits aren't counted
                </p>
                <span v-else />
                <Button
                    variant="outline"
                    class="border-slate-300 bg-white text-slate-700 hover:bg-slate-50"
                    as-child
                >
                    <a :href="publicRoutes.pdf.url(token)" download
                        ><Download /> Download PDF</a
                    >
                </Button>
            </div>

            <ProposalDocument :proposal="proposal" :agency="agency">
                <!-- Signed record, shown on the PDF too -->
                <section
                    v-if="proposal.status === 'accepted'"
                    class="rounded-lg border border-emerald-200 bg-emerald-50 p-4 text-sm text-emerald-900"
                >
                    Accepted by
                    <span class="font-semibold">{{
                        proposal.accepted_by
                    }}</span>
                    on {{ respondedOn() }}.
                </section>
            </ProposalDocument>

            <!-- Answer -->
            <div
                class="rounded-xl bg-white p-6 shadow-sm ring-1 ring-slate-200 print:hidden"
            >
                <div
                    v-if="proposal.status === 'accepted'"
                    class="flex gap-3 text-sm"
                >
                    <CheckCircle2 class="size-6 shrink-0 text-emerald-500" />
                    <div>
                        <p class="font-semibold text-slate-900">
                            Thank you, it's accepted
                        </p>
                        <p>
                            {{ agency.name }} has been told and will be in touch
                            about the next steps.
                        </p>
                    </div>
                </div>

                <div
                    v-else-if="proposal.status === 'declined'"
                    class="flex gap-3 text-sm"
                >
                    <XCircle class="size-6 shrink-0 text-slate-400" />
                    <div>
                        <p class="font-semibold text-slate-900">
                            You declined this proposal
                        </p>
                        <p>
                            Thanks for letting {{ agency.name }} know. You can
                            still contact them if anything changes.
                        </p>
                    </div>
                </div>

                <div
                    v-else-if="proposal.status === 'expired'"
                    class="flex gap-3 text-sm"
                >
                    <Clock class="size-6 shrink-0 text-amber-500" />
                    <div>
                        <p class="font-semibold text-slate-900">
                            This proposal has expired
                        </p>
                        <p>
                            Please contact {{ agency.name }} for an updated one.
                        </p>
                    </div>
                </div>

                <p v-else-if="!open" class="text-sm">
                    This is a draft. Send it to let the business answer.
                </p>

                <form
                    v-else-if="!declining"
                    class="space-y-4"
                    @submit.prevent="accept"
                >
                    <div>
                        <h2 class="text-lg font-semibold text-slate-900">
                            Ready to go ahead?
                        </h2>
                        <p class="text-sm text-slate-500">
                            Type your name to accept this proposal.
                            {{ agency.name }} will be in touch about the next
                            steps.
                        </p>
                    </div>
                    <label class="grid gap-1.5 text-sm font-medium">
                        Your full name
                        <input
                            v-model="acceptForm.name"
                            autocomplete="name"
                            :disabled="preview"
                            class="h-10 rounded-md border border-slate-300 bg-white px-3 text-slate-900 outline-none focus-visible:border-[var(--accent)] focus-visible:ring-2 focus-visible:ring-[var(--accent)]/30"
                        />
                        <InputError :message="acceptForm.errors.name" />
                    </label>
                    <label class="flex items-start gap-2 text-sm">
                        <input
                            v-model="acceptForm.agree"
                            type="checkbox"
                            :disabled="preview"
                            class="mt-0.5 size-4 accent-[var(--accent)]"
                        />
                        I accept this proposal, its price and its terms.
                    </label>
                    <InputError :message="acceptForm.errors.agree" />
                    <div class="flex flex-wrap items-center gap-3">
                        <Button
                            type="submit"
                            class="bg-[var(--accent)] text-white hover:bg-[var(--accent)]/90"
                            :disabled="
                                preview ||
                                acceptForm.processing ||
                                !acceptForm.name.trim() ||
                                !acceptForm.agree
                            "
                        >
                            <Loader2
                                v-if="acceptForm.processing"
                                class="animate-spin"
                            />
                            <CheckCircle2 v-else />
                            Accept proposal
                        </Button>
                        <button
                            type="button"
                            class="text-sm text-slate-500 underline-offset-4 hover:underline disabled:opacity-50"
                            :disabled="preview"
                            @click="declining = true"
                        >
                            Decline
                        </button>
                    </div>
                </form>

                <form v-else class="space-y-4" @submit.prevent="decline">
                    <div>
                        <h2 class="text-lg font-semibold text-slate-900">
                            Decline this proposal?
                        </h2>
                        <p class="text-sm text-slate-500">
                            A short reason helps {{ agency.name }} (optional).
                        </p>
                    </div>
                    <Textarea
                        v-model="declineForm.reason"
                        rows="3"
                        class="border-slate-300 bg-white text-slate-900"
                        placeholder="e.g. The budget is too high right now."
                    />
                    <InputError :message="declineForm.errors.reason" />
                    <div class="flex flex-wrap gap-3">
                        <Button
                            type="submit"
                            variant="outline"
                            class="border-slate-300 bg-white text-slate-700 hover:bg-slate-50"
                            :disabled="declineForm.processing"
                        >
                            <Loader2
                                v-if="declineForm.processing"
                                class="animate-spin"
                            />
                            Decline proposal
                        </Button>
                        <button
                            type="button"
                            class="text-sm text-slate-500 underline-offset-4 hover:underline"
                            @click="declining = false"
                        >
                            Back
                        </button>
                    </div>
                </form>
            </div>

            <p class="text-center text-xs text-slate-400 print:hidden">
                Sent with Tourverse
            </p>
        </div>
    </main>
</template>
