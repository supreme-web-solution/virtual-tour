export type ProjectStatus =
    | 'awaiting_payment'
    | 'awaiting_assets'
    | 'in_production'
    | 'client_review'
    | 'revisions'
    | 'published'
    | 'delivered';

export const projectStatusClasses: Record<ProjectStatus, string> = {
    awaiting_payment: 'bg-amber-500/15 text-amber-700 dark:text-amber-300',
    awaiting_assets: 'bg-orange-500/15 text-orange-700 dark:text-orange-300',
    in_production: 'bg-sky-500/15 text-sky-700 dark:text-sky-300',
    client_review: 'bg-violet-500/15 text-violet-700 dark:text-violet-300',
    revisions: 'bg-rose-500/15 text-rose-700 dark:text-rose-300',
    published: 'bg-emerald-500/15 text-emerald-700 dark:text-emerald-300',
    delivered: 'bg-muted text-muted-foreground',
};

export type ProjectMessage = {
    id: number;
    from_client: boolean;
    author: string;
    kind: 'comment' | 'revision' | 'approval';
    body: string;
    created_at: string | null;
};
