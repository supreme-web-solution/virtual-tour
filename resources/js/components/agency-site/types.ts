export type SiteSectionKey =
    | 'services'
    | 'industries'
    | 'portfolio'
    | 'pricing'
    | 'about'
    | 'testimonials'
    | 'booking'
    | 'contact';

export type SiteTemplate = 'modern' | 'classic' | 'bold';

export type SiteFont = 'sans' | 'serif' | 'rounded';

export type SiteContent = {
    hero: {
        headline: string;
        subheadline: string | null;
        cta_label: string;
        banner_asset_id: string | null;
    };
    services: {
        enabled: boolean;
        title: string;
        intro: string | null;
        items: { title: string; description: string }[];
    };
    industries: { enabled: boolean; title: string; intro: string | null };
    portfolio: { enabled: boolean; title: string; intro: string | null };
    pricing: { enabled: boolean; title: string; intro: string | null };
    about: { enabled: boolean; title: string; body: string | null };
    testimonials: {
        enabled: boolean;
        items: { quote: string; author: string; role: string }[];
    };
    booking: { enabled: boolean; title: string; intro: string | null };
    contact: { enabled: boolean; title: string; intro: string | null };
    layout: { order: SiteSectionKey[] };
    socials: Record<
        'facebook' | 'instagram' | 'linkedin' | 'youtube' | 'tiktok' | 'x',
        string
    >;
    seo: { title: string; description: string };
};

export type AgencySiteData = {
    template: SiteTemplate;
    font: SiteFont;
    content: SiteContent;
    banner_url: string | null;
    brand: {
        name: string;
        logo_url: string | null;
        primary_color: string;
        secondary_color: string;
        accent_color: string;
        white_label: boolean;
        site_name: string;
    };
    contact: {
        email: string | null;
        phone: string | null;
        whatsapp: string | null;
        location: string | null;
        service_areas: string | null;
    };
    markets: { value: string; label: string; pitch: string }[];
    tours: {
        id: string;
        title: string;
        description: string | null;
        location: string | null;
        cover_url: string | null;
        scenes_count: number;
        url: string;
    }[];
    gallery_url: string | null;
    packages: SitePackage[];
};

export type SitePackage = {
    id: string;
    name: string;
    description: string | null;
    price_cents: number;
    currency: string;
    billing: 'one_off' | 'monthly' | 'yearly';
    billing_label: string;
    scenes: number | null;
    includes_hotspots: boolean;
    includes_floor_plan: boolean;
    includes_branding: boolean;
    delivery_days: number | null;
    hosting_months: number | null;
    add_ons: { name: string; price_cents: number }[];
    is_featured: boolean;
    is_active: boolean;
};

/** Every part of the page the editor can select. */
export type SitePart = 'hero' | SiteSectionKey;
