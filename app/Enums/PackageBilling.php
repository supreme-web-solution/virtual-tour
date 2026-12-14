<?php

namespace App\Enums;

/**
 * How a service package is charged.
 */
enum PackageBilling: string
{
    case OneOff = 'one_off';
    case Monthly = 'monthly';
    case Yearly = 'yearly';

    public function label(): string
    {
        return match ($this) {
            self::OneOff => 'One-off',
            self::Monthly => 'Per month',
            self::Yearly => 'Per year',
        };
    }

    /**
     * @return list<array{value: string, label: string}>
     */
    public static function options(): array
    {
        return array_map(fn (self $billing): array => ['value' => $billing->value, 'label' => $billing->label()], self::cases());
    }
}
