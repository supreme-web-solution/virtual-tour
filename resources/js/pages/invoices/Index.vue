<script setup lang="ts">
import { Head, router, useForm } from '@inertiajs/vue3';
import { Check, Copy, Mail, Plus, Receipt, Repeat, Wallet } from '@lucide/vue';
import { computed, ref } from 'vue';
import HostingDialog from '@/components/billing/HostingDialog.vue';
import InvoiceDialog from '@/components/billing/InvoiceDialog.vue';
import PaymentProviders from '@/components/billing/PaymentProviders.vue';
import { billingField, invoiceStatus } from '@/components/billing/types';
import type {
    HostingRow,
    InvoicePrefill,
    InvoiceRow,
    PaymentProviderCard,
    PaymentSettings,
    PlanOption,
    TourOption,
} from '@/components/billing/types';
import EmptyState from '@/components/EmptyState.vue';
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
import { formatDate, formatMoney } from '@/lib/format';
import hostingRoutes from '@/routes/hosting';
import invoiceRoutes from '@/routes/invoices';
import type { Option } from '@/types';

type Money = Record<string, number>;

const props = defineProps<{
    invoices: (InvoiceRow & { client: string; can_email: boolean })[];
    hosting: HostingRow[];
    summary: {
        paid_this_month: Money;
        paid_all_time: Money;
        outstanding: Money;
        overdue: Money;
        monthly_recurring: Money;
        by_industry: {
            industry: string;
            currency: string;
            total_cents: number;
        }[];
    };
    settings: PaymentSettings;
    providers: PaymentProviderCard[];
    prefill: InvoicePrefill | null;
    currency: string;
    clients: Option[];
    tours: TourOption[];
    plans: PlanOption[];
    canEdit: boolean;
    canManage: boolean;
}>();

type Tab = 'invoices' | 'hosting' | 'payment';
const tab = ref<Tab>('invoices');
const tabs = [
    { value: 'invoices' as const, label: 'Invoices', icon: Receipt },
    { value: 'hosting' as const, label: 'Regular payments', icon: Repeat },
    { value: 'payment' as const, label: 'How clients pay', icon: Wallet },
];

/** Amounts are listed per currency, never added together. */
const money = (totals: Money): string =>
    Object.entries(totals)
        .map(([currency, cents]) => formatMoney(cents, currency))
        .join(' + ') || formatMoney(0, props.currency);

const cards = computed(() => [
    { label: 'Paid this month', value: money(props.summary.paid_this_month) },
    { label: 'Waiting to be paid', value: money(props.summary.outstanding) },
    { label: 'Overdue', value: money(props.summary.overdue) },
    {
        label: 'Regular income a month',
        value: money(props.summary.monthly_recurring),
    },
]);

const needsPaymentDetails = computed(
    () =>
        !props.settings.payment_link &&
        !props.settings.instructions &&
        !props.providers.some(
            (provider) => provider.enabled && provider.works_with_currency,
        ),
);

const paidVia = (invoice: InvoiceRow): string => {
    const provider = props.providers.find(
        (item) => item.value === invoice.paid_method,
    );

    return provider ? ` by ${provider.label}` : '';
};

const creating = ref(props.prefill !== null);
const addingHosting = ref(false);

const paying = ref<InvoiceRow | null>(null);
const paid = useForm({
    method: 'bank_transfer',
    paid_on: new Date().toISOString().slice(0, 10),
});

function markPaid(): void {
    if (!paying.value) {
        return;
    }

    paid.post(invoiceRoutes.paid.url(paying.value.id), {
        preserveScroll: true,
        onSuccess: () => (paying.value = null),
    });
}

const copied = ref<string | null>(null);

async function copy(invoice: InvoiceRow): Promise<void> {
    await navigator.clipboard.writeText(invoice.url);
    copied.value = invoice.id;
    setTimeout(() => (copied.value = null), 2000);
}

function send(invoice: InvoiceRow): void {
    router.post(
        invoiceRoutes.send.url(invoice.id),
        {},
        { preserveScroll: true },
    );
}

function cancel(invoice: InvoiceRow): void {
    if (
        confirm(`Cancel ${invoice.number}? The client will no longer owe it.`)
    ) {
        router.post(
            invoiceRoutes.void.url(invoice.id),
            {},
            { preserveScroll: true },
        );
    }
}

function setHosting(item: HostingRow, status: HostingRow['status']): void {
    router.patch(
        hostingRoutes.update.url(item.id),
        { status },
        { preserveScroll: true },
    );
}

function removeHosting(item: HostingRow): void {
    if (confirm(`Remove "${item.name}" for ${item.client}?`)) {
        router.delete(hostingRoutes.destroy.url(item.id), {
            preserveScroll: true,
        });
    }
}

const settingsForm = useForm({
    payment_link: props.settings.payment_link ?? '',
    instructions: props.settings.instructions ?? '',
    send_reminders: props.settings.send_reminders,
    suspend_unpaid: props.settings.suspend_unpaid,
    grace_days: props.settings.grace_days,
});

function saveSettings(): void {
    settingsForm.put(invoiceRoutes.settings.url(), { preserveScroll: true });
}
</script>

<template>
    <Head title="Invoices" />

    <div class="flex flex-col gap-5 p-4 sm:p-6">
        <PageHeader
            title="Invoices"
            :icon="Receipt"
            tone="violet"
            description="Ask clients for money, see who has paid, and charge for hosting automatically."
        >
            <template v-if="canEdit && clients.length">
                <Button v-if="tab === 'hosting'" @click="addingHosting = true"
                    ><Plus /> New regular payment</Button
                >
                <Button v-else @click="creating = true"
                    ><Plus /> New invoice</Button
                >
            </template>
        </PageHeader>

        <button
            v-if="needsPaymentDetails && tab !== 'payment'"
            type="button"
            class="rounded-xl border border-amber-500/40 bg-amber-500/10 p-3 text-left text-sm"
            @click="tab = 'payment'"
        >
            <span class="font-semibold">Tell clients how to pay you.</span>
            Connect Stripe or PayPal, or add your bank details →
        </button>

        <div class="grid grid-cols-2 gap-3 lg:grid-cols-4">
            <div
                v-for="card in cards"
                :key="card.label"
                class="rounded-xl border bg-card p-4"
            >
                <p class="text-xs text-muted-foreground">{{ card.label }}</p>
                <p class="mt-1 text-xl font-semibold">{{ card.value }}</p>
            </div>
        </div>

        <div class="flex flex-wrap gap-1.5">
            <button
                v-for="item in tabs"
                :key="item.value"
                type="button"
                class="flex items-center gap-1.5 rounded-full border px-3 py-1.5 text-sm transition-colors"
                :class="
                    tab === item.value
                        ? 'border-primary bg-primary text-primary-foreground'
                        : 'bg-card text-muted-foreground hover:text-foreground'
                "
                @click="tab = item.value"
            >
                <component :is="item.icon" class="size-4" />
                {{ item.label }}
            </button>
        </div>

        <template v-if="tab === 'invoices'">
            <EmptyState
                v-if="!invoices.length"
                :icon="Receipt"
                title="No invoices yet"
                :description="
                    clients.length
                        ? 'Create one for a client, or use “Create invoice” on a project.'
                        : 'Invoices are for your clients. Win one with a proposal, or add a client first.'
                "
            >
                <Button
                    v-if="canEdit && clients.length"
                    @click="creating = true"
                    ><Plus /> New invoice</Button
                >
            </EmptyState>
            <ul v-else class="divide-y rounded-xl border bg-card">
                <li
                    v-for="invoice in invoices"
                    :key="invoice.id"
                    class="flex flex-wrap items-center gap-3 p-4"
                >
                    <div class="min-w-48 flex-1">
                        <p class="text-sm font-medium">
                            {{ invoice.client }}
                            <span class="text-muted-foreground"
                                >· {{ invoice.number }}</span
                            >
                        </p>
                        <p class="truncate text-xs text-muted-foreground">
                            {{ invoice.description }} ·
                            {{
                                invoice.status === 'paid'
                                    ? `paid ${formatDate(invoice.paid_at)}${paidVia(invoice)}`
                                    : `due ${formatDate(invoice.due_on)}`
                            }}
                        </p>
                    </div>
                    <p class="text-sm font-semibold">
                        {{ formatMoney(invoice.total_cents, invoice.currency) }}
                    </p>
                    <span
                        class="rounded-full px-2 py-0.5 text-xs font-medium"
                        :class="invoiceStatus[invoice.status].class"
                        >{{ invoiceStatus[invoice.status].label }}</span
                    >
                    <div class="flex flex-wrap gap-1.5">
                        <Button
                            size="sm"
                            variant="ghost"
                            @click="copy(invoice)"
                        >
                            <Check v-if="copied === invoice.id" />
                            <Copy v-else />
                            {{ copied === invoice.id ? 'Copied' : 'Link' }}
                        </Button>
                        <template
                            v-if="
                                canEdit &&
                                (invoice.status === 'open' ||
                                    invoice.status === 'overdue')
                            "
                        >
                            <Button
                                v-if="invoice.can_email"
                                size="sm"
                                variant="ghost"
                                @click="send(invoice)"
                                ><Mail />
                                {{
                                    invoice.sent_at ? 'Resend' : 'Email'
                                }}</Button
                            >
                            <Button
                                size="sm"
                                variant="ghost"
                                @click="cancel(invoice)"
                                >Cancel</Button
                            >
                            <Button size="sm" @click="paying = invoice"
                                >Mark paid</Button
                            >
                        </template>
                    </div>
                </li>
            </ul>
            <div
                v-if="summary.by_industry.length"
                class="rounded-xl border bg-card p-4"
            >
                <h2 class="text-sm font-semibold">
                    Where your money comes from
                </h2>
                <ul class="mt-2 space-y-1 text-sm">
                    <li
                        v-for="row in summary.by_industry"
                        :key="row.industry + row.currency"
                        class="flex justify-between gap-2"
                    >
                        <span class="capitalize">{{
                            row.industry.replace(/_/g, ' ')
                        }}</span>
                        <span class="font-medium">{{
                            formatMoney(row.total_cents, row.currency)
                        }}</span>
                    </li>
                </ul>
            </div>
        </template>

        <template v-else-if="tab === 'hosting'">
            <EmptyState
                v-if="!hosting.length"
                :icon="Repeat"
                title="No regular payments yet"
                description="Charge a client every month or year to keep their tour online. We create and email each invoice a week before it is due."
            >
                <Button
                    v-if="canEdit && clients.length"
                    @click="addingHosting = true"
                    ><Plus /> New regular payment</Button
                >
            </EmptyState>
            <ul v-else class="divide-y rounded-xl border bg-card">
                <li
                    v-for="item in hosting"
                    :key="item.id"
                    class="flex flex-wrap items-center gap-3 p-4"
                >
                    <div class="min-w-48 flex-1">
                        <p class="text-sm font-medium">
                            {{ item.client }}
                            <span class="text-muted-foreground"
                                >· {{ item.name }}</span
                            >
                        </p>
                        <p class="text-xs text-muted-foreground">
                            <template v-if="item.tour"
                                >{{ item.tour }} ·
                            </template>
                            next due {{ formatDate(item.next_renewal_on) }}
                        </p>
                    </div>
                    <p class="text-sm font-semibold">
                        {{ formatMoney(item.price_cents, item.currency) }}
                        <span class="font-normal text-muted-foreground"
                            >/
                            {{
                                item.billing === 'yearly' ? 'year' : 'month'
                            }}</span
                        >
                    </p>
                    <span
                        class="rounded-full px-2 py-0.5 text-xs font-medium capitalize"
                        :class="
                            item.status === 'active'
                                ? invoiceStatus.paid.class
                                : item.status === 'suspended'
                                  ? invoiceStatus.overdue.class
                                  : invoiceStatus.void.class
                        "
                        >{{
                            item.status === 'suspended' ? 'Paused' : item.status
                        }}</span
                    >
                    <div v-if="canEdit" class="flex gap-1.5">
                        <Button
                            v-if="item.status === 'active'"
                            size="sm"
                            variant="ghost"
                            @click="setHosting(item, 'suspended')"
                            >Pause</Button
                        >
                        <Button
                            v-else
                            size="sm"
                            variant="ghost"
                            @click="setHosting(item, 'active')"
                            >Resume</Button
                        >
                        <Button
                            v-if="item.status !== 'cancelled'"
                            size="sm"
                            variant="ghost"
                            @click="setHosting(item, 'cancelled')"
                            >Stop charging</Button
                        >
                        <Button
                            v-else
                            size="sm"
                            variant="ghost"
                            @click="removeHosting(item)"
                            >Remove</Button
                        >
                    </div>
                </li>
            </ul>
        </template>

        <div v-else class="max-w-4xl space-y-6">
            <PaymentProviders
                :providers="providers"
                :currency="currency"
                :can-manage="canManage"
            />

            <form
                class="max-w-xl space-y-4 rounded-xl border bg-card p-5"
                @submit.prevent="saveSettings"
            >
                <h2 class="font-semibold">Other ways to pay, and reminders</h2>
                <p class="text-sm text-muted-foreground">
                    For bank transfer or your own payment link, mark the invoice
                    paid yourself when the money arrives.
                </p>
                <fieldset :disabled="!canManage" class="space-y-4">
                    <label class="grid gap-1.5 text-sm font-medium">
                        Your online payment link
                        <input
                            v-model="settingsForm.payment_link"
                            type="url"
                            placeholder="https://buy.stripe.com/your-link"
                            :class="billingField"
                        />
                        <span class="text-xs font-normal text-muted-foreground"
                            >From Stripe, PayPal or any other. Invoices show a
                            “Pay online” button.</span
                        >
                        <InputError
                            :message="settingsForm.errors.payment_link"
                        />
                    </label>
                    <label class="grid gap-1.5 text-sm font-medium">
                        Bank details or other instructions
                        <Textarea
                            v-model="settingsForm.instructions"
                            rows="4"
                            placeholder="Bank name, account name, account number"
                        />
                    </label>
                    <label class="flex items-start gap-2 text-sm">
                        <input
                            v-model="settingsForm.send_reminders"
                            type="checkbox"
                            class="mt-0.5 size-4 accent-primary"
                        />
                        Email a reminder 1 and 7 days after an invoice is due
                    </label>
                    <label class="flex items-start gap-2 text-sm">
                        <input
                            v-model="settingsForm.suspend_unpaid"
                            type="checkbox"
                            class="mt-0.5 size-4 accent-primary"
                        />
                        Pause a client's tour when their regular payment is
                        unpaid
                    </label>
                    <label
                        v-if="settingsForm.suspend_unpaid"
                        class="flex items-center gap-2 text-sm"
                    >
                        Days to wait after the due date
                        <input
                            v-model.number="settingsForm.grace_days"
                            type="number"
                            min="1"
                            max="90"
                            :class="[billingField, '!w-20']"
                        />
                    </label>
                </fieldset>
                <Button
                    v-if="canManage"
                    type="submit"
                    :disabled="settingsForm.processing"
                    >Save</Button
                >
                <p v-else class="text-xs text-muted-foreground">
                    Only owners and admins can change this.
                </p>
            </form>
        </div>

        <InvoiceDialog
            v-model:open="creating"
            :clients="clients"
            :currency="currency"
            :prefill="prefill"
        />
        <HostingDialog
            v-model:open="addingHosting"
            :clients="clients"
            :tours="tours"
            :plans="plans"
            :currency="currency"
        />

        <Dialog
            :open="paying !== null"
            @update:open="(value) => !value && (paying = null)"
        >
            <DialogContent>
                <DialogHeader>
                    <DialogTitle>Mark {{ paying?.number }} paid</DialogTitle>
                    <DialogDescription
                        >Only do this once the money has reached
                        you.</DialogDescription
                    >
                </DialogHeader>
                <form class="space-y-4" @submit.prevent="markPaid">
                    <label class="grid gap-1.5 text-sm font-medium">
                        How did they pay?
                        <NativeSelect
                            v-model="paid.method"
                            :options="[
                                {
                                    value: 'bank_transfer',
                                    label: 'Bank transfer',
                                },
                                {
                                    value: 'payment_link',
                                    label: 'Online payment link',
                                },
                                { value: 'cash', label: 'Cash' },
                                { value: 'other', label: 'Other' },
                            ]"
                        />
                    </label>
                    <label class="grid gap-1.5 text-sm font-medium">
                        Date received
                        <input
                            v-model="paid.paid_on"
                            type="date"
                            :class="billingField"
                        />
                        <InputError :message="paid.errors.paid_on" />
                    </label>
                    <Button
                        type="submit"
                        class="w-full"
                        :disabled="paid.processing"
                        >Mark paid</Button
                    >
                </form>
            </DialogContent>
        </Dialog>
    </div>
</template>
