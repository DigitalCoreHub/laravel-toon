<?php

declare(strict_types=1);

namespace DigitalCoreHub\Toon\Exceptions;

use Throwable;

/**
 * Marker for every exception this package throws.
 *
 * Catch this to handle any TOON failure regardless of direction.
 */
interface ToonException extends Throwable {}
