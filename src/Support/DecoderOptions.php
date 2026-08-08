<?php

declare(strict_types=1);

namespace DigitalCoreHub\Toon\Support;

use DigitalCoreHub\Toon\Exceptions\ToonDecodeException;

/**
 * Decoder options (SPEC §13).
 */
final class DecoderOptions
{
    /**
     * @param bool $associative Return JSON objects as associative arrays rather than stdClass.
     * @param int $maxDepth Documented nesting limit; guards the host stack (SPEC §15).
     */
    public function __construct(
        public readonly int $indentSize = 2,
        public readonly bool $strict = true,
        public readonly bool $associative = true,
        public readonly int $maxDepth = 512,
    ) {
        if ($this->indentSize < 1 || $this->indentSize > 8) {
            throw ToonDecodeException::invalidIndentSize($this->indentSize);
        }
    }

    /**
     * @param array<string, mixed> $options
     */
    public static function make(array $options = []): self
    {
        return new self(
            indentSize: (int) ($options['indent_size'] ?? $options['indentSize'] ?? 2),
            strict: (bool) ($options['strict'] ?? true),
            associative: (bool) ($options['associative'] ?? $options['assoc'] ?? true),
            maxDepth: (int) ($options['max_depth'] ?? $options['maxDepth'] ?? 512),
        );
    }
}
