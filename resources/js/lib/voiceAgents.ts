/** The look of each ready-made voice agent, shared by the AI Calling pages. */
export interface VoicePersona {
    tagline: string;
    best: string;
    glow: string;
}

export const voicePersonas: Record<string, VoicePersona> = {
    tour_pitch: {
        tagline: 'Pitches your virtual tours to a business',
        best: 'Prospects you have not contacted',
        glow: 'from-blue-500/30 via-sky-400/15',
    },
    no_tour: {
        tagline: 'Offers a free sample tour to businesses without one',
        best: 'Businesses with no tour yet',
        glow: 'from-violet-500/30 via-fuchsia-400/15',
    },
    follow_up: {
        tagline: 'Calls back about the sample or message you sent',
        best: 'Contacted prospects',
        glow: 'from-emerald-500/30 via-teal-400/15',
    },
};

export const voicePersona = (key?: string | null): VoicePersona =>
    voicePersonas[key ?? ''] ?? voicePersonas.tour_pitch;

export const voiceAvatar = (key?: string | null): string =>
    `/images/voice-agents/${key && voicePersonas[key] ? key : 'tour_pitch'}.webp?v=2`;
