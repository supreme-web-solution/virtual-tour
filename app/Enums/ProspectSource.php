<?php

namespace App\Enums;

/**
 * How a prospect got into the list.
 */
enum ProspectSource: string
{
    case Manual = 'manual';
    case Import = 'import';
    case Website = 'website';
    case Discovery = 'discovery';

    public function label(): string
    {
        return match ($this) {
            self::Manual => 'Added by hand',
            self::Import => 'CSV import',
            self::Website => 'Website enquiry',
            self::Discovery => 'Business search',
        };
    }
}
