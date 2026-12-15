<?php

namespace App\Services\Payments;

/**
 * What the provider itself says about a payment attempt.
 */
class PaymentState
{
    private function __construct(
        public string $status,
        public int $amountCents = 0,
        public string $currency = '',
    ) {}

    public static function paid(int $amountCents, string $currency): self
    {
        return new self('paid', $amountCents, strtoupper($currency));
    }

    public static function pending(): self
    {
        return new self('pending');
    }

    public static function failed(): self
    {
        return new self('failed');
    }
}
