import type { ComputedRef, InjectionKey } from 'vue';
import { inject } from 'vue';
import type { SiteTheme } from '@/components/agency-site/theme';
import type {
    AgencySiteData,
    SitePageKey,
    SitePart,
} from '@/components/agency-site/types';

/**
 * What every part of the site needs from the page that holds it: the data, the
 * template's look, which page is showing and how to move between pages. In the
 * editor, clicking a part selects it and clicking a menu item changes the page
 * shown in the preview; on the live site they are ordinary links.
 */
export type SiteContext = {
    site: ComputedRef<AgencySiteData>;
    theme: ComputedRef<SiteTheme>;
    page: ComputedRef<SitePageKey>;
    editing: ComputedRef<boolean>;
    selected: ComputedRef<SitePart | null>;
    enquiryUrl: ComputedRef<string | null>;
    formToken: ComputedRef<string | null>;
    /** Pages in the menu, in order. */
    pages: ComputedRef<AgencySiteData['pages']>;
    hasPage: (key: SitePageKey) => boolean;
    hrefFor: (key: SitePageKey) => string;
    goTo: (key: SitePageKey, event?: Event) => void;
    /** Where the main "book" button leads, or null when there is no such page. */
    ctaPage: ComputedRef<SitePageKey | null>;
    variant: (
        part: keyof AgencySiteData['content']['design']['variants'],
    ) => string;
    /** Props that make a section selectable in the editor. */
    part: (part: SitePart) => Record<string, unknown>;
};

export const siteKey: InjectionKey<SiteContext> = Symbol('agency-site');

export function useSite(): SiteContext {
    const context = inject(siteKey);

    if (!context) {
        throw new Error('useSite must be used inside an AgencySite.');
    }

    return context;
}
