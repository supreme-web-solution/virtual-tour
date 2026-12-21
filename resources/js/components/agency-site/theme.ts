import type { SiteTemplate } from '@/components/agency-site/types';

/**
 * How each template looks: classes for the page, text, cards, buttons and
 * form fields. Brand colours come in as CSS variables (--site-primary,
 * --site-secondary and --site-accent), so every template takes the agency's
 * own colours.
 */
export type SiteTheme = {
    dark: boolean;
    root: string;
    muted: string;
    alt: string;
    card: string;
    panel: string;
    heading: string;
    eyebrow: string;
    input: string;
    nav: string;
    button: string;
    chip: string;
    line: string;
};

export const themes: Record<SiteTemplate, SiteTheme> = {
    modern: {
        dark: false,
        root: 'bg-white text-slate-900',
        muted: 'text-slate-600',
        alt: 'bg-slate-50',
        card: 'rounded-2xl border border-slate-200 bg-white shadow-sm',
        panel: 'rounded-3xl bg-slate-900 text-white',
        heading: 'font-semibold tracking-tight',
        eyebrow: 'text-xs font-semibold uppercase tracking-[0.18em]',
        input: 'rounded-lg border-slate-300 bg-white text-slate-900 placeholder:text-slate-400',
        nav: 'bg-white/85 text-slate-900 backdrop-blur border-b border-slate-200/70',
        button: 'rounded-full',
        chip: 'rounded-full border border-slate-200 bg-white',
        line: 'border-slate-200',
    },
    classic: {
        dark: false,
        root: 'bg-[#faf7f2] text-stone-900',
        muted: 'text-stone-600',
        alt: 'bg-white',
        card: 'rounded-md border border-stone-200 bg-white',
        panel: 'rounded-md bg-stone-900 text-stone-50',
        heading: 'font-serif font-medium',
        eyebrow: 'text-xs uppercase tracking-[0.25em] font-serif italic',
        input: 'rounded-sm border-stone-300 bg-white text-stone-900 placeholder:text-stone-400',
        nav: 'bg-[#faf7f2]/90 text-stone-900 backdrop-blur border-b border-stone-200',
        button: 'rounded-sm',
        chip: 'rounded-sm border border-stone-300 bg-white',
        line: 'border-stone-200',
    },
    bold: {
        dark: true,
        root: 'text-white',
        muted: 'text-white/70',
        alt: 'bg-black/25',
        card: 'rounded-xl bg-white/[0.06] ring-1 ring-white/10',
        panel: 'rounded-xl bg-white text-slate-900',
        heading: 'font-black uppercase tracking-tight',
        eyebrow: 'text-xs font-bold uppercase tracking-[0.2em]',
        input: 'rounded-lg border-white/15 bg-white/10 text-white placeholder:text-white/40',
        nav: 'text-white backdrop-blur bg-black/30 border-b border-white/10',
        button: 'rounded-lg',
        chip: 'rounded-lg bg-white/10 ring-1 ring-white/15',
        line: 'border-white/10',
    },
    midnight: {
        dark: true,
        root: 'bg-[#070b16] text-slate-100',
        muted: 'text-slate-400',
        alt: 'bg-white/[0.03]',
        card: 'rounded-2xl bg-white/[0.04] ring-1 ring-white/10 backdrop-blur',
        panel: 'rounded-3xl bg-gradient-to-br from-white/10 to-white/[0.02] ring-1 ring-white/15',
        heading: 'font-semibold tracking-tight',
        eyebrow: 'text-xs font-medium uppercase tracking-[0.3em]',
        input: 'rounded-xl border-white/10 bg-white/5 text-white placeholder:text-slate-500',
        nav: 'bg-[#070b16]/70 text-slate-100 backdrop-blur-xl border-b border-white/10',
        button: 'rounded-full',
        chip: 'rounded-full bg-white/5 ring-1 ring-white/10',
        line: 'border-white/10',
    },
    fresh: {
        dark: false,
        root: 'bg-gradient-to-b from-sky-50 via-white to-emerald-50/40 text-slate-800',
        muted: 'text-slate-600',
        alt: 'bg-white/70',
        card: 'rounded-3xl border border-white bg-white shadow-lg shadow-sky-900/5',
        panel: 'rounded-[2rem] bg-gradient-to-br from-sky-500/10 to-emerald-500/10 ring-1 ring-sky-900/5',
        heading: 'font-bold tracking-tight',
        eyebrow: 'text-xs font-bold uppercase tracking-[0.16em]',
        input: 'rounded-2xl border-slate-200 bg-white text-slate-900 placeholder:text-slate-400',
        nav: 'bg-white/80 text-slate-800 backdrop-blur border-b border-white',
        button: 'rounded-full',
        chip: 'rounded-full bg-white shadow-sm ring-1 ring-slate-900/5',
        line: 'border-slate-200',
    },
    studio: {
        dark: false,
        root: 'bg-[#f3eee7] text-neutral-900',
        muted: 'text-neutral-600',
        alt: 'bg-[#ebe4da]',
        card: 'rounded-none border border-neutral-900/15 bg-[#f9f6f1]',
        panel: 'rounded-none bg-neutral-900 text-[#f3eee7]',
        heading: 'font-serif font-normal tracking-tight',
        eyebrow: 'text-[0.7rem] font-medium uppercase tracking-[0.3em]',
        input: 'rounded-none border-neutral-900/25 bg-[#f9f6f1] text-neutral-900 placeholder:text-neutral-500',
        nav: 'bg-[#f3eee7]/95 text-neutral-900 border-b border-neutral-900/15',
        button: 'rounded-none',
        chip: 'rounded-none border border-neutral-900/20',
        line: 'border-neutral-900/15',
    },
};

export const fonts = {
    sans: 'ui-sans-serif, system-ui, -apple-system, "Segoe UI", Roboto, "Helvetica Neue", Arial, sans-serif',
    serif: 'Georgia, Cambria, "Times New Roman", Times, serif',
    rounded:
        'ui-rounded, "SF Pro Rounded", "Nunito", "Varela Round", system-ui, sans-serif',
} as const;
