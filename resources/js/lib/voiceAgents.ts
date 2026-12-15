/** The look of each ready-made voice agent, shared by the AI Calling pages. */
export interface VoicePersona {
    tagline: string;
    best: string;
    glow: string;
}

export const voicePersonas: Record<string, VoicePersona> = {
    website_pitch: {
        tagline: 'Pitches the website you built for them',
        best: 'Prospects with a preview',
        glow: 'from-blue-500/30 via-sky-400/15',
    },
    no_website: {
        tagline: 'Offers a website to businesses without one',
        best: 'Prospects with no website',
        glow: 'from-violet-500/30 via-fuchsia-400/15',
    },
    follow_up: {
        tagline: 'Calls back about a preview you sent',
        best: 'Contacted prospects',
        glow: 'from-emerald-500/30 via-teal-400/15',
    },
};

export const voicePersona = (key?: string | null): VoicePersona =>
    voicePersonas[key ?? ''] ?? voicePersonas.website_pitch;

export const voiceAvatar = (key?: string | null): string =>
    `/images/voice-agents/${key && voicePersonas[key] ? key : 'website_pitch'}.webp?v=2`;
