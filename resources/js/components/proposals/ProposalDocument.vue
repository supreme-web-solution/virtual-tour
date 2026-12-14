<script setup lang="ts">
import { computed } from 'vue';
import { formatMoney } from '@/lib/format';
import type {
    ProposalAgency,
    ProposalDocumentData,
} from '@/components/proposals/types';

/**
 * The proposal as a printable document, in the agency's branding. Always
 * light, like paper, so it reads and prints the same everywhere.
 */
const props = defineProps<{
    proposal: ProposalDocumentData;
    agency: ProposalAgency;
}>();

const accent = computed(() =>
    props.agency.color && /^#[0-9a-f]{6}$/i.test(props.agency.color)
        ? props.agency.color
        : '#0f766e',
);

function paragraphs(text: string): string[] {
    return text
        .split(/\n\s*\n/)
        .map((part) => part.trim())
        .filter(Boolean);
}

function longDate(iso: string | null): string {
    if (!iso) {
        return '';
    }

    return new Date(
        iso.length === 10 ? `${iso}T12:00:00` : iso,
    ).toLocaleDateString(undefined, {
        day: 'numeric',
        month: 'long',
        year: 'numeric',
    });
}

const scope = computed(() => props.proposal.content.scope.filter(Boolean));
const deliverables = computed(() =>
    props.proposal.content.deliverables.filter(Boolean),
);
const contact = computed(() =>
    [props.agency.email, props.agency.phone, props.agency.website].filter(
        (line): line is string => Boolean(line),
    ),
);
</script>

<template>
    <article
        class="proposal-document mx-auto w-full max-w-3xl bg-white text-[15px] leading-relaxed text-slate-700 shadow-sm ring-1 ring-slate-200 print:max-w-none print:shadow-none print:ring-0"
        :style="{ '--accent': accent }"
    >
        <div class="h-2 bg-[var(--accent)]" />
        <div class="space-y-10 p-8 sm:p-12">
            <header class="flex flex-wrap items-start justify-between gap-6">
                <div class="flex items-center gap-3">
                    <img
                        v-if="agency.logo_url"
                        :src="agency.logo_url"
                        :alt="agency.name"
                        class="h-12 w-auto max-w-40 object-contain"
                    />
                    <span
                        v-else
                        class="text-xl font-semibold text-[var(--accent)]"
                        >{{ agency.name }}</span
                    >
                </div>
                <div class="text-right text-xs text-slate-500">
                    <p
                        v-if="agency.logo_url"
                        class="font-medium text-slate-700"
                    >
                        {{ agency.name }}
                    </p>
                    <p v-for="line in contact" :key="line">{{ line }}</p>
                </div>
            </header>

            <div class="space-y-2">
                <p
                    class="text-xs font-semibold tracking-widest text-[var(--accent)] uppercase"
                >
                    Proposal
                </p>
                <h1 class="text-3xl font-semibold text-slate-900">
                    {{ proposal.title || 'Untitled proposal' }}
                </h1>
                <p class="text-sm text-slate-500">
                    <template
                        v-if="proposal.business || proposal.recipient_name"
                        >Prepared for
                        <span class="font-medium text-slate-700">{{
                            [proposal.recipient_name, proposal.business]
                                .filter(Boolean)
                                .join(', ')
                        }}</span>
                        ·
                    </template>
                    {{
                        longDate(proposal.created_at) ||
                        longDate(new Date().toISOString())
                    }}
                    <template v-if="proposal.valid_until">
                        · Valid until {{ longDate(proposal.valid_until) }}
                    </template>
                </p>
            </div>

            <section v-if="proposal.content.overview.trim()" class="space-y-3">
                <h2
                    class="text-sm font-semibold tracking-wide text-slate-900 uppercase"
                >
                    Overview
                </h2>
                <p
                    v-for="(paragraph, index) in paragraphs(
                        proposal.content.overview,
                    )"
                    :key="index"
                    class="whitespace-pre-line"
                >
                    {{ paragraph }}
                </p>
            </section>

            <section v-if="proposal.content.solution.trim()" class="space-y-3">
                <h2
                    class="text-sm font-semibold tracking-wide text-slate-900 uppercase"
                >
                    Our recommendation
                </h2>
                <p
                    v-for="(paragraph, index) in paragraphs(
                        proposal.content.solution,
                    )"
                    :key="index"
                    class="whitespace-pre-line"
                >
                    {{ paragraph }}
                </p>
            </section>

            <div
                v-if="scope.length || deliverables.length"
                class="grid gap-8 sm:grid-cols-2 print:grid-cols-2"
            >
                <section v-if="scope.length" class="space-y-3">
                    <h2
                        class="text-sm font-semibold tracking-wide text-slate-900 uppercase"
                    >
                        Scope of work
                    </h2>
                    <ul class="space-y-2">
                        <li
                            v-for="(line, index) in scope"
                            :key="index"
                            class="flex gap-2"
                        >
                            <span
                                class="mt-2.5 size-1.5 shrink-0 rounded-full bg-[var(--accent)]"
                            />
                            {{ line }}
                        </li>
                    </ul>
                </section>
                <section v-if="deliverables.length" class="space-y-3">
                    <h2
                        class="text-sm font-semibold tracking-wide text-slate-900 uppercase"
                    >
                        What you get
                    </h2>
                    <ul class="space-y-2">
                        <li
                            v-for="(line, index) in deliverables"
                            :key="index"
                            class="flex gap-2"
                        >
                            <span
                                class="mt-2.5 size-1.5 shrink-0 rounded-full bg-[var(--accent)]"
                            />
                            {{ line }}
                        </li>
                    </ul>
                </section>
            </div>

            <section class="break-inside-avoid space-y-3">
                <h2
                    class="text-sm font-semibold tracking-wide text-slate-900 uppercase"
                >
                    Investment
                </h2>
                <table class="w-full text-sm">
                    <tbody>
                        <tr
                            v-for="(item, index) in proposal.items"
                            :key="index"
                            class="border-b border-slate-200"
                        >
                            <td class="py-3 pr-4 align-top">
                                <p class="font-medium text-slate-900">
                                    {{ item.name }}
                                </p>
                                <p
                                    v-if="item.description"
                                    class="text-xs text-slate-500"
                                >
                                    {{ item.description }}
                                </p>
                            </td>
                            <td
                                class="py-3 text-right align-top whitespace-nowrap tabular-nums"
                            >
                                {{
                                    formatMoney(
                                        item.price_cents,
                                        proposal.currency,
                                    )
                                }}
                            </td>
                        </tr>
                        <tr v-if="!proposal.items.length">
                            <td class="py-3 text-slate-400" colspan="2">
                                No items yet
                            </td>
                        </tr>
                    </tbody>
                    <tfoot>
                        <tr>
                            <td class="pt-4 font-semibold text-slate-900">
                                Total
                            </td>
                            <td
                                class="pt-4 text-right text-lg font-semibold whitespace-nowrap text-[var(--accent)] tabular-nums"
                            >
                                {{
                                    formatMoney(
                                        proposal.total_cents,
                                        proposal.currency,
                                    )
                                }}
                            </td>
                        </tr>
                    </tfoot>
                </table>
            </section>

            <section v-if="proposal.content.timeline.trim()" class="space-y-3">
                <h2
                    class="text-sm font-semibold tracking-wide text-slate-900 uppercase"
                >
                    Timeline
                </h2>
                <p class="whitespace-pre-line">
                    {{ proposal.content.timeline }}
                </p>
            </section>

            <section
                v-if="proposal.content.payment_terms.trim()"
                class="space-y-3"
            >
                <h2
                    class="text-sm font-semibold tracking-wide text-slate-900 uppercase"
                >
                    Payment terms
                </h2>
                <p class="whitespace-pre-line">
                    {{ proposal.content.payment_terms }}
                </p>
            </section>

            <section v-if="proposal.content.terms.trim()" class="space-y-3">
                <h2
                    class="text-sm font-semibold tracking-wide text-slate-900 uppercase"
                >
                    Terms
                </h2>
                <p class="text-sm whitespace-pre-line text-slate-500">
                    {{ proposal.content.terms }}
                </p>
            </section>

            <slot />
        </div>
    </article>
</template>
