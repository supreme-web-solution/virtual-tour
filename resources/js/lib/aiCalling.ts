import { index } from '@/routes/ai-calling';

/** A prospect as the prospect picker lists it. */
export interface PickableProspect {
    id: number;
    name: string;
    category: string | null;
    city: string | null;
    number: string;
    has_email: boolean;
    status: string;
    blocked?: boolean;
}

/** Who to call: ticked prospects, or everyone matching the filters bar the unticked ones. */
export interface ProspectSelection {
    select_all: boolean;
    prospect_ids: number[];
    excluded_ids: number[];
    filters?: Partial<{
        search: string;
        stage: string;
        no_email: boolean;
        not_called: boolean;
    }>;
}

export const noProspects = (): ProspectSelection => ({
    select_all: false,
    prospect_ids: [],
    excluded_ids: [],
    filters: {},
});

export const hasProspects = (selection: ProspectSelection): boolean =>
    selection.select_all || selection.prospect_ids.length > 0;

/**
 * Addresses of the AI Calling screens for the workspace being viewed:
 * `url()` is the overview, `url('/agents')` a page under it.
 */
export function useAiCallingUrl(): (path?: string) => string {
    return (path = '') => index.url() + path;
}
