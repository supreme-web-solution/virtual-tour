<?php

namespace App\Services\Voice;

use RuntimeException;

/**
 * The carrier refused a purchase because another number was bought within the last few minutes.
 * It counts the whole platform account, so that may have been someone else's. Nothing was
 * bought: asking again with confirmation goes through.
 */
class RecentPurchaseException extends RuntimeException {}
