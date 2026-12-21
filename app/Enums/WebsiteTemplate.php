<?php

namespace App\Enums;

/**
 * Looks an agency website can take. Content is the same; colours, type and the
 * default mix of layouts differ. Every layout can still be changed one by one.
 */
enum WebsiteTemplate: string
{
    case Modern = 'modern';
    case Classic = 'classic';
    case Bold = 'bold';
    case Midnight = 'midnight';
    case Fresh = 'fresh';
    case Studio = 'studio';

    public function label(): string
    {
        return match ($this) {
            self::Modern => 'Modern',
            self::Classic => 'Classic',
            self::Bold => 'Bold',
            self::Midnight => 'Midnight',
            self::Fresh => 'Fresh',
            self::Studio => 'Studio',
        };
    }

    public function description(): string
    {
        return match ($this) {
            self::Modern => 'Clean and bright with a full-width photo. Suits hotels and venues.',
            self::Classic => 'Elegant serif headings and a split banner. Suits real estate.',
            self::Bold => 'Dark, high-contrast and confident. Suits studios and commercial work.',
            self::Midnight => 'Immersive dark with a soft glow, made to show off 360° tours.',
            self::Fresh => 'Light, airy and rounded with gentle colour. Suits restaurants and schools.',
            self::Studio => 'Warm neutrals and editorial type. Suits boutiques and design-led work.',
        };
    }

    /**
     * @return list<array{value: string, label: string, description: string}>
     */
    public static function options(): array
    {
        return array_map(fn (self $template): array => [
            'value' => $template->value,
            'label' => $template->label(),
            'description' => $template->description(),
        ], self::cases());
    }
}
