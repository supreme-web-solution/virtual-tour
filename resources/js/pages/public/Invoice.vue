<script setup lang="ts">
import { Head, useForm, usePage, usePoll } from '@inertiajs/vue3';
import { CheckCircle2, Download, ExternalLink, Lock } from '@lucide/vue';
import { computed, watch } from 'vue';
import type { InvoiceRow } from '@/components/billing/types';
import type { ProposalAgency } from '@/components/proposals/types';
import { formatDate, formatMoney } from '@/lib/format';

const props = defineProps<{
    invoice: InvoiceRow & {
        items: {
            description: string;
            quantity: number;
            unit_cents: number;
        }[];
        notes: string | null;
        created_at: string | null;
        client: string;
    };
    agency: ProposalAgency;
    payment: { payment_link: string | null; instructions: string | null };
    online: { provider: string; label: string; test_mode: boolean }[];
    notice: 'paid' | 'pending' | 'failed' | 'cancelled' | null;
    payUrl: string;
    pdfUrl: string;
}>();

const form = useForm({});
const page = usePage();
const payError = computed(
    () => (page.props.errors as Record<string, string>).payment,
);
const hasOtherWays = computed(() =>
    Boolean(props.payment.payment_link || props.payment.instructions),
);

function pay(provider: string): void {
    form.post(`${props.payUrl}/${provider}`, { preserveScroll: true });
}

// While a payment is being confirmed the page keeps itself up to date.
const { start, stop } = usePoll(
    8000,
    { only: ['invoice', 'online'] },
    { autoStart: false },
);
watch(
    () => props.notice === 'pending' && props.invoice.status !== 'paid',
    (waiting) => (waiting ? start() : stop()),
    { immediate: true },
);

const accent = computed(() =>
    props.agency.color && /^#[0-9a-f]{6}$/i.test(props.agency.color)
        ? props.agency.color
        : '#0f766e',
);
const money = (cents: number) => formatMoney(cents, props.invoice.currency);
</script>

<template>
    <Head :title="`${invoice.number} · ${agency.name}`">
        <meta name="robots" content="noindex, nofollow" />
    </Head>

    <main
        class="min-h-svh bg-slate-100 pb-12 text-slate-700"
        :style="{ '--accent': accent }"
    >
        <div class="h-1.5 bg-[var(--accent)]" />
        <div class="mx-auto max-w-2xl space-y-4 px-4 pt-8">
            <div
                class="rounded-xl bg-white p-6 shadow-sm ring-1 ring-slate-200"
            >
                <header class="flex flex-wrap justify-between gap-4">
                    <div>
                        <img
                            v-if="agency.logo_url"
                            :src="agency.logo_url"
                            :alt="agency.name"
                            class="h-10 w-auto max-w-40 object-contain"
                        />
                        <p
                            v-else
                            class="text-lg font-semibold text-[var(--accent)]"
                        >
                            {{ agency.name }}
                        </p>
                        <p class="mt-1 text-sm text-slate-500">
                            {{ agency.email }}
                        </p>
                    </div>
                    <div class="text-right text-sm">
                        <p class="text-lg font-semibold text-slate-900">
                            {{
                                invoice.status === 'paid'
                                    ? 'Receipt'
                                    : 'Invoice'
                            }}
                            {{ invoice.number }}
                        </p>
                        <p>For {{ invoice.client }}</p>
                        <p>Due {{ formatDate(invoice.due_on) }}</p>
                    </div>
                </header>

                <table class="mt-6 w-full text-sm">
                    <tbody>
                        <tr
                            v-for="(item, index) in invoice.items"
                            :key="index"
                            class="border-t border-slate-100"
                        >
                            <td class="py-2 pr-2">
                                {{ item.description }}
                                <span
                                    v-if="item.quantity > 1"
                                    class="text-slate-500"
                                    >× {{ item.quantity }}</span
                                >
                            </td>
                            <td class="py-2 text-right whitespace-nowrap">
                                {{ money(item.quantity * item.unit_cents) }}
                            </td>
                        </tr>
                        <tr class="border-t-2 border-[var(--accent)]">
                            <td class="py-3 font-semibold text-slate-900">
                                Total
                            </td>
                            <td
                                class="py-3 text-right text-xl font-semibold text-slate-900"
                            >
                                {{ money(invoice.total_cents) }}
                            </td>
                        </tr>
                    </tbody>
                </table>
                <p v-if="invoice.notes" class="text-sm whitespace-pre-line">
                    {{ invoice.notes }}
                </p>
            </div>

            <div
                v-if="invoice.status === 'paid'"
                class="flex items-center gap-2 rounded-xl bg-emerald-50 p-4 text-sm font-medium text-emerald-800"
            >
                <CheckCircle2 class="size-5" /> Paid
                {{ formatDate(invoice.paid_at) }}. Thank you.
            </div>
            <div
                v-else-if="invoice.status === 'void'"
                class="rounded-xl bg-white p-4 text-sm"
            >
                This invoice has been cancelled. Nothing is owed.
            </div>
            <div
                v-else
                class="space-y-3 rounded-xl bg-white p-6 shadow-sm ring-1 ring-slate-200"
            >
                <h2 class="font-semibold text-slate-900">How to pay</h2>

                <p
                    v-if="notice === 'pending'"
                    class="rounded-md bg-amber-50 p-3 text-sm text-amber-800"
                    role="status"
                >
                    We are confirming your payment. This page updates by itself.
                    Please do not pay again.
                </p>
                <p
                    v-else-if="notice === 'cancelled' || notice === 'failed'"
                    class="rounded-md bg-slate-100 p-3 text-sm"
                    role="status"
                >
                    {{
                        notice === 'failed'
                            ? 'That payment did not go through.'
                            : 'Payment cancelled.'
                    }}
                    Nothing was charged. You can try again.
                </p>
                <p
                    v-if="payError"
                    class="rounded-md bg-rose-50 p-3 text-sm text-rose-800"
                    role="alert"
                >
                    {{ payError }}
                </p>

                <template v-if="online.length">
                    <button
                        v-for="(option, index) in online"
                        :key="option.provider"
                        type="button"
                        class="flex w-full items-center justify-center gap-2 rounded-md px-4 py-3 text-sm font-semibold hover:opacity-90 disabled:opacity-60"
                        :class="
                            index === 0
                                ? 'bg-[var(--accent)] text-white'
                                : 'border border-slate-300 text-slate-800'
                        "
                        :disabled="form.processing"
                        @click="pay(option.provider)"
                    >
                        <Lock class="size-4" />
                        Pay {{ money(invoice.total_cents) }} with
                        {{ option.label }}
                    </button>
                    <p class="text-xs text-slate-500">
                        You finish on
                        {{
                            online.length > 1
                                ? 'a secure page'
                                : online[0].label
                        }}. Your card details are never seen by us.
                    </p>
                    <p
                        v-if="online.some((option) => option.test_mode)"
                        class="text-xs font-medium text-amber-700"
                    >
                        Test mode: no real money will be taken.
                    </p>
                    <p
                        v-if="hasOtherWays"
                        class="border-t border-slate-100 pt-3 text-sm font-medium text-slate-900"
                    >
                        Or pay another way
                    </p>
                </template>

                <a
                    v-if="payment.payment_link"
                    :href="payment.payment_link"
                    target="_blank"
                    rel="noopener noreferrer"
                    class="flex items-center justify-center gap-2 rounded-md bg-[var(--accent)] px-4 py-3 text-sm font-semibold text-white hover:opacity-90"
                    >Pay {{ money(invoice.total_cents) }} online
                    <ExternalLink class="size-4"
                /></a>
                <p
                    v-if="payment.instructions"
                    class="text-sm whitespace-pre-line"
                >
                    {{ payment.instructions }}
                </p>
                <p v-if="!hasOtherWays && !online.length" class="text-sm">
                    Contact {{ agency.name }} for payment details.
                </p>
                <p v-if="hasOtherWays" class="text-xs text-slate-500">
                    Paying another way? Please quote {{ invoice.number }}. You
                    pay {{ agency.name }} directly.
                </p>
            </div>

            <a
                :href="pdfUrl"
                class="inline-flex items-center gap-1.5 text-sm font-medium text-slate-600 hover:underline"
                ><Download class="size-4" /> Download PDF</a
            >
        </div>
    </main>
</template>
