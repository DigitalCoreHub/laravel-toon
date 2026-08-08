<?php

declare(strict_types=1);

namespace DigitalCoreHub\Toon\Exceptions;

use RuntimeException;

/**
 * Thrown when a TOON document cannot be decoded.
 *
 * Carries the 1-based line number the failure was detected on so callers can
 * point users at the offending line.
 */
class ToonDecodeException extends RuntimeException implements ToonException
{
    public function __construct(
        string $message,
        /**
         * 1-based line of the TOON document. Deliberately not named `$line`:
         * that one is already taken by Exception and refers to this PHP file.
         */
        public readonly ?int $sourceLine = null,
    ) {
        parent::__construct($sourceLine === null ? $message : "{$message} (line {$sourceLine})");
    }

    public static function at(?int $sourceLine, string $message): self
    {
        return new self($message, $sourceLine);
    }

    public static function invalidIndentSize(int $size): self
    {
        return new self("Indent size must be between 1 and 8 spaces, got {$size}.");
    }

    public static function malformedUtf8(): self
    {
        return new self('Input is not well-formed UTF-8 (SPEC §4).');
    }

    public static function maxDepthExceeded(int $maxDepth, ?int $line = null): self
    {
        return new self("Maximum nesting depth of {$maxDepth} exceeded.", $line);
    }
}
