<?php

namespace App\Enums;

/**
 * The kinds of sales message the AI writer can draft.
 */
enum OutreachKind: string
{
    case ColdEmail = 'cold_email';
    case FollowUp = 'follow_up';
    case Whatsapp = 'whatsapp';
    case Instagram = 'instagram';
    case Linkedin = 'linkedin';
    case CallScript = 'call_script';

    public function label(): string
    {
        return match ($this) {
            self::ColdEmail => 'Cold email',
            self::FollowUp => 'Follow-up email',
            self::Whatsapp => 'WhatsApp message',
            self::Instagram => 'Instagram DM',
            self::Linkedin => 'LinkedIn message',
            self::CallScript => 'Call script',
        };
    }

    public function isEmail(): bool
    {
        return in_array($this, [self::ColdEmail, self::FollowUp], true);
    }

    /**
     * The channel a message of this kind is sent through, if any.
     */
    public function channel(): ?OutreachChannel
    {
        return match ($this) {
            self::ColdEmail, self::FollowUp => OutreachChannel::Email,
            self::Whatsapp => OutreachChannel::Whatsapp,
            self::Instagram => OutreachChannel::Instagram,
            self::Linkedin => OutreachChannel::Linkedin,
            self::CallScript => null,
        };
    }

    /**
     * Writing guidance for the AI, per kind.
     */
    public function guidance(): string
    {
        return match ($this) {
            self::ColdEmail => 'A first cold email. A specific, non-spammy subject line under 60 characters. 90 to 150 words. One clear call to action, such as a short call or a free sample scene.',
            self::FollowUp => 'A short, polite follow-up to an earlier email that got no reply. A subject line that can start with "Re:" or be new. 50 to 90 words. Add one new reason to reply.',
            self::Whatsapp => 'A WhatsApp message. Warm and conversational, 40 to 80 words, short paragraphs, at most one emoji. No subject.',
            self::Instagram => 'An Instagram direct message. Casual and friendly, 30 to 60 words, mention something about their business. No subject.',
            self::Linkedin => 'A LinkedIn connection or InMail message. Professional, 50 to 90 words. No subject.',
            self::CallScript => 'A phone call script: an opener, two or three discovery questions, a short pitch, answers to two common objections (price, timing), and a close asking for a meeting. Use short labelled sections. No subject.',
        };
    }

    /**
     * @return list<array{value: string, label: string}>
     */
    public static function options(): array
    {
        return array_map(fn (self $kind): array => ['value' => $kind->value, 'label' => $kind->label()], self::cases());
    }
}
