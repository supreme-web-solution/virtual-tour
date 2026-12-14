import type { Option } from '@/types';

export type InvoiceRow = {
    id: string;
    number: string;
    total_cents: number;
    currency: string;
    status: 'open' | 'overdue' | 'paid' | 'void';
    due_on: string;
    sent_at: string | null;
    paid_at: string | null;
    description: string;
    url: string;
};

export type HostingRow = {
    id: string;
    name: string;
    price_cents: number;
    currency: string;
    billing: 'monthly' | 'yearly';
    next_renewal_on: string;
    status: 'active' | 'suspended' | 'cancelled';
    client: string;
    tour: string | null;
};

export type PaymentSettings = {
    payment_link: string | null;
    instructions: string | null;
    send_reminders: boolean;
    suspend_unpaid: boolean;
    grace_days: number;
};

export type TourOption = Option & { client: string | null };

export type PlanOption = Option & {
    price: number;
    billing: 'monthly' | 'yearly';
};

export type InvoicePrefill = {
    client: string;
    project: string;
    description: string;
    amount: number | null;
};

export const invoiceStatus: Record<
    InvoiceRow['status'],
    { label: string; class: string }
> = {
    open: {
        label: 'Waiting',
        class: 'bg-amber-500/15 text-amber-700 dark:text-amber-300',
    },
    overdue: {
        label: 'Overdue',
        class: 'bg-rose-500/15 text-rose-700 dark:text-rose-300',
    },
    paid: {
        label: 'Paid',
        class: 'bg-emerald-500/15 text-emerald-700 dark:text-emerald-300',
    },
    void: { label: 'Cancelled', class: 'bg-muted text-muted-foreground' },
};

export const billingField =
    'h-9 w-full rounded-md border border-input bg-card px-3 text-sm shadow-xs outline-none focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50 disabled:opacity-60 dark:bg-input/30';
