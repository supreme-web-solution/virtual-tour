<?php

namespace App\Services\Payments;

use Carbon\CarbonInterface;

/**
 * What the provider itself says about a subscription.
 */
final readonly class RemoteSubscription
{
    public const PENDING = 'pending';

    public const TRIALING = 'trialing';

    public const ACTIVE = 'active';

    public const PAST_DUE = 'past_due';

    public const CANCELLED = 'cancelled';

    public function __construct(
        public string $state,
        public ?string $id = null,
        public ?CarbonInterface $periodEnd = null,
        public ?int $amountCents = null,
        public ?string $currency = null,
        public ?string $reference = null,
    ) {}
}
