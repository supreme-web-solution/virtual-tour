<?php

namespace App\Services\Capture;

use RuntimeException;

/**
 * The photos do not cover the whole room, so there is no usable 360° image.
 */
class CaptureHasGaps extends RuntimeException {}
