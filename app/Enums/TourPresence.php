<?php

namespace App\Enums;

/**
 * Whether a prospect already shows a virtual tour online, as far as the
 * agency has checked. Only "verified" values are claims; the rest is unknown.
 */
enum TourPresence: string
{
    case Unknown = 'unknown';
    case HasTour = 'has_tour';
    case NoTour = 'no_tour';

    public function label(): string
    {
        return match ($this) {
            self::Unknown => 'Not checked',
            self::HasTour => 'Has a virtual tour',
            self::NoTour => 'No virtual tour',
        };
    }

    /**
     * @return list<array{value: string, label: string}>
     */
    public static function options(): array
    {
        return array_map(fn (self $presence): array => ['value' => $presence->value, 'label' => $presence->label()], self::cases());
    }
}
