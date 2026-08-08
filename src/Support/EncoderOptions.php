<?php

declare(strict_types=1);

namespace DigitalCoreHub\Toon\Support;

use DigitalCoreHub\Toon\Exceptions\ToonEncodeException;

/**
 * Encoder options (SPEC §13).
 */
final class EncoderOptions
{
    public function __construct(
        public readonly int $indentSize = 2,
        public readonly Delimiter $delimiter = Delimiter::Comma,
    ) {
        if ($this->indentSize < 1 || $this->indentSize > 8) {
            throw ToonEncodeException::invalidIndentSize($this->indentSize);
        }
    }

    /**
     * @param array<string, mixed> $options
     */
    public static function make(array $options = []): self
    {
        $delimiter = $options['delimiter'] ?? Delimiter::Comma;

        return new self(
            indentSize: (int) ($options['indent_size'] ?? $options['indentSize'] ?? 2),
            delimiter: Delimiter::parse(is_string($delimiter) || $delimiter instanceof Delimiter ? $delimiter : Delimiter::Comma),
        );
    }

    public function indent(int $depth): string
    {
        return str_repeat(' ', $depth * $this->indentSize);
    }
}
