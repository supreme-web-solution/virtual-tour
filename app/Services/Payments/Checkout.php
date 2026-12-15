<?php

namespace App\Services\Payments;

/**
 * What a provider's payment page needs to show and where to send the client after.
 */
class Checkout
{
    public function __construct(
        public string $title,
        public string $customerEmail,
        public string $returnUrl,
        public string $cancelUrl,
    ) {}
}
