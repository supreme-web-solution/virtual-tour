<?php

namespace App\Enums;

/**
 * Whether a client's hosting is running, paused for non-payment, or ended.
 */
enum HostingStatus: string
{
    case Active = 'active';
    case Suspended = 'suspended';
    case Cancelled = 'cancelled';
}
