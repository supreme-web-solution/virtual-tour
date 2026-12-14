<?php

namespace App\Enums;

/**
 * Looks an agency website can take. Content is the same; layout and style differ.
 */
enum WebsiteTemplate: string
{
    case Modern = 'modern';
    case Classic = 'classic';
    case Bold = 'bold';

    public function label(): string
    {
        return match ($this) {
            self::Modern => 'Modern',
            self::Classic => 'Classic',
            self::Bold => 'Bold',
        };
    }

    public function description(): string
    {
        return match ($this) {
            self::Modern => 'Clean and bright with a full-width banner. Suits hotels and venues.',
            self::Classic => 'Elegant serif headings and a split banner. Suits real estate.',
            self::Bold => 'Dark, high-contrast and confident. Suits studios and commercial work.',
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
