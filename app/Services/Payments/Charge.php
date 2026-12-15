<?php

namespace App\Services\Payments;

use App\Models\InvoicePayment;
use App\Models\PlanPayment;

/**
 * The part of a payment attempt a provider needs to know about, whoever is paying whom.
 */
class Charge
{
    public function __construct(
        public string $reference,
        public int $amountCents,
        public string $currency,
        public ?string $externalId = null,
    ) {}

    public static function of(InvoicePayment|PlanPayment $payment): self
    {
        return new self($payment->reference, (int) $payment->amount_cents, $payment->currency, $payment->external_id);
    }
}
