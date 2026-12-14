<?php

namespace App\Enums;

/**
 * Where a message was sent.
 */
enum OutreachChannel: string
{
    case Email = 'email';
    case Whatsapp = 'whatsapp';
    case Instagram = 'instagram';
    case Linkedin = 'linkedin';
    case Sms = 'sms';
    case Other = 'other';

    public function label(): string
    {
        return match ($this) {
            self::Email => 'Email',
            self::Whatsapp => 'WhatsApp',
            self::Instagram => 'Instagram',
            self::Linkedin => 'LinkedIn',
            self::Sms => 'SMS',
            self::Other => 'Other',
        };
    }

    /**
     * @return list<array{value: string, label: string}>
     */
    public static function options(): array
    {
        return array_map(fn (self $channel): array => ['value' => $channel->value, 'label' => $channel->label()], self::cases());
    }
}
