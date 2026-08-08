<?php

declare(strict_types=1);

namespace DigitalCoreHub\Toon\Exceptions;

/**
 * @deprecated 1.0.0 Catch {@see ToonDecodeException} instead. Kept so that
 *             0.x `catch (InvalidToonFormatException $e)` blocks keep working;
 *             it will be removed in 2.0.
 */
class InvalidToonFormatException extends ToonDecodeException {}
