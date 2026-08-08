<?php

declare(strict_types=1);

namespace DigitalCoreHub\Toon\Exceptions;

use InvalidArgumentException;

/**
 * Thrown when a value cannot be encoded to TOON.
 */
class ToonEncodeException extends InvalidArgumentException implements ToonException
{
    public static function invalidIndentSize(int $size): self
    {
        return new self("Indent size must be between 1 and 8 spaces, got {$size}.");
    }

    public static function unsupportedDelimiter(string $delimiter): self
    {
        return new self(sprintf(
            'Unsupported delimiter %s. TOON supports comma, tab and pipe (SPEC §11).',
            json_encode($delimiter),
        ));
    }

    public static function malformedUtf8(string $context): self
    {
        return new self(
            "Cannot encode {$context}: the value is not well-formed UTF-8. ".
            'Unpaired surrogates and invalid byte sequences are not representable in TOON (SPEC §3).'
        );
    }

    public static function unsupportedType(mixed $value): self
    {
        return new self(sprintf(
            'Cannot encode value of type %s to TOON.',
            get_debug_type($value),
        ));
    }

    public static function invalidJson(string $message): self
    {
        return new self("Invalid JSON string provided: {$message}.");
    }

    public static function maxDepthExceeded(int $maxDepth): self
    {
        return new self("Maximum nesting depth of {$maxDepth} exceeded while normalizing the value.");
    }
}
