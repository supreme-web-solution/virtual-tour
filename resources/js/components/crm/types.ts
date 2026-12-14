export type ActivityType =
    | 'note'
    | 'call'
    | 'meeting'
    | 'message'
    | 'email'
    | 'stage_change'
    | 'converted'
    | 'proposal_sent'
    | 'proposal_viewed'
    | 'proposal_accepted'
    | 'proposal_declined'
    | 'client_approved'
    | 'revision_requested'
    | 'project_request';

export type CrmActivity = {
    id: string;
    type: ActivityType;
    type_label: string;
    channel: string | null;
    channel_label: string | null;
    subject: string | null;
    body: string | null;
    meta: { from_label?: string; to_label?: string; to?: string };
    user: string | null;
    mine: boolean;
    occurred_at: string;
};
