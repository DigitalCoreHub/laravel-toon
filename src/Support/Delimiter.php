<?php

declare(strict_types=1);

namespace DigitalCoreHub\Toon\Support;

use DigitalCoreHub\Toon\Exceptions\ToonEncodeException;

/**
 * The three delimiters TOON supports (SPEC §11).
 *
 * The enum's backing value is the literal character used to join and split
 * values; {@see self::headerSymbol()} is what a header declares inside its
 * bracket segment, which is the empty string for the default comma.
 */
enum Delimiter: string
{
    case Comma = ',';
    case Tab = "\t";
    case Pipe = '|';

    /**
     * The character a header writes inside its bracket segment to declare
     * this delimiter. Comma is the default and declares nothing (SPEC §6).
     */
    public function headerSymbol(): string
    {
        return $this === self::Comma ? '' : $this->value;
    }

    /**
     * Resolve a delimiter from a bracket segment's delimiter symbol.
     */
    public static function fromSymbol(string $symbol): self
    {
        return match ($symbol) {
            '', ',' => self::Comma,
            "\t" => self::Tab,
            '|' => self::Pipe,
            default => throw ToonEncodeException::unsupportedDelimiter($symbol),
        };
    }

    /**
     * Resolve a delimiter from a config-friendly name or the literal character.
     */
    public static function parse(self|string $value): self
    {
        if ($value instanceof self) {
            return $value;
        }

        return match (strtolower($value)) {
            'comma', ',' => self::Comma,
            'tab', "\t", '\t' => self::Tab,
            'pipe', '|' => self::Pipe,
            default => throw ToonEncodeException::unsupportedDelimiter($value),
        };
    }
}
