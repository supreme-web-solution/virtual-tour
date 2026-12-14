<?php

namespace App\Enums;

/**
 * Where an invoice stands. "Overdue" is an open invoice past its due date,
 * so it is worked out rather than stored.
 */
enum InvoiceStatus: string
{
    case Open = 'open';
    case Paid = 'paid';
    case Void = 'void';
}
