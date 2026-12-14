export type ProposalStatus =
    | 'draft'
    | 'sent'
    | 'viewed'
    | 'accepted'
    | 'declined'
    | 'expired';

export type ProposalContent = {
    overview: string;
    solution: string;
    scope: string[];
    deliverables: string[];
    timeline: string;
    payment_terms: string;
    terms: string;
};

export type ProposalItem = {
    name: string;
    description: string | null;
    price_cents: number;
};

/** What the proposal document shows, to the agency and the business. */
export type ProposalDocumentData = {
    title: string;
    recipient_name: string | null;
    business: string | null;
    content: ProposalContent;
    items: ProposalItem[];
    currency: string;
    total_cents: number;
    valid_until: string | null;
    created_at: string | null;
};

export type ProposalAgency = {
    name: string;
    logo_url: string | null;
    color: string | null;
    email: string | null;
    phone: string | null;
    website: string | null;
};

export const statusLabels: Record<ProposalStatus, string> = {
    draft: 'Draft',
    sent: 'Sent',
    viewed: 'Viewed',
    accepted: 'Accepted',
    declined: 'Declined',
    expired: 'Expired',
};

export const statusClasses: Record<ProposalStatus, string> = {
    draft: 'bg-muted text-muted-foreground',
    sent: 'bg-sky-500/15 text-sky-700 dark:text-sky-300',
    viewed: 'bg-violet-500/15 text-violet-700 dark:text-violet-300',
    accepted: 'bg-emerald-500/15 text-emerald-700 dark:text-emerald-300',
    declined: 'bg-rose-500/15 text-rose-700 dark:text-rose-300',
    expired: 'bg-amber-500/15 text-amber-700 dark:text-amber-300',
};
