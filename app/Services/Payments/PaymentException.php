<?php

namespace App\Services\Payments;

use RuntimeException;

/**
 * A payment provider refused or could not be reached. The message is safe to
 * show to the person on screen.
 */
class PaymentException extends RuntimeException {}
