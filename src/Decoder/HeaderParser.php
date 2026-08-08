<?php

declare(strict_types=1);

namespace DigitalCoreHub\Toon\Decoder;

use DigitalCoreHub\Toon\Exceptions\ToonDecodeException;
use DigitalCoreHub\Toon\Support\DecoderOptions;
use DigitalCoreHub\Toon\Support\Delimiter;
use DigitalCoreHub\Toon\Support\Field;

/**
 * Recognises and parses header lines against the SPEC §6 grammar.
 *
 * Returns null in two distinct situations, which the caller treats alike:
 * the line is plainly not a header (no bracket segment, or a colon before it),
 * or it is a malformed header and the decoder is lenient enough to reparse it
 * as a key-value line. In strict mode the malformed case throws instead.
 */
final class HeaderParser
{
    /** Bracket segment: length, optional keyed marker, optional delimiter symbol. */
    private const BRACKET = '/^(0|[1-9][0-9]*)(:?)([\t|]?)$/';

    public function __construct(
        private readonly DecoderOptions $options = new DecoderOptions,
    ) {}

    public function parse(string $content, ?int $line = null): ?Header
    {
        $bracket = Scanner::findUnquoted($content, '[');

        if ($bracket === null) {
            return null;
        }

        $colon = Scanner::findUnquoted($content, ':');

        // İlk tırnaksız iki nokta köşeli parantezten önce geliyorsa bu satır
        // hiçbir zaman başlık değildir, düz anahtar-değer satırıdır (SPEC §5.2).
        if ($colon !== null && $colon < $bracket) {
            return null;
        }

        $key = $this->parseKey(substr($content, 0, $bracket), $line);

        if ($key === false) {
            return null;
        }

        $close = Scanner::findUnquoted($content, ']', $bracket + 1);

        if ($close === null) {
            return $this->malformed($line, 'Unterminated bracket segment');
        }

        $inner = substr($content, $bracket + 1, $close - $bracket - 1);

        if (preg_match(self::BRACKET, $inner, $matches) !== 1) {
            return $this->malformed($line, sprintf('Malformed bracket segment "[%s]"', $inner));
        }

        $length = (int) $matches[1];
        $keyed = $matches[2] === ':';
        $delimiter = Delimiter::fromSymbol($matches[3]);

        $position = $close + 1;
        $fields = null;

        if (($content[$position] ?? '') === '{') {
            $parsed = $this->parseFieldList($content, $position, $delimiter->value, $line);

            if ($parsed === null) {
                return $this->malformed($line, 'Malformed field list');
            }

            [$fields, $position] = $parsed;
        }

        if (($content[$position] ?? '') !== ':') {
            return $this->malformed($line, 'Header must end with a colon directly after the bracket segment and field list');
        }

        if ($keyed && $fields === null) {
            return $this->malformed($line, 'A keyed header requires a field list');
        }

        $rest = trim(substr($content, $position + 1), ' ');

        // Alan listesi taşıyan başlık satır içi değer taşıyamaz (SPEC §6).
        if ($fields !== null && $rest !== '') {
            return $this->malformed($line, 'A fields-bearing header carries no inline content');
        }

        if ($fields !== null && $this->options->strict) {
            $this->assertNoDuplicateFields($fields, $line);
        }

        return new Header($key, $length, $delimiter, $keyed, $fields, $rest);
    }

    /**
     * @return string|null|false Decoded key, null when keyless, false when malformed.
     */
    private function parseKey(string $keyPart, ?int $line): string|null|false
    {
        if ($keyPart === '') {
            return null;
        }

        if (str_starts_with($keyPart, '"')) {
            $read = Scanner::readQuoted($keyPart, 0);

            // Tırnaklı anahtar tam olarak köşeli parantezin önünde bitmeli;
            // arada bir şey kalıyorsa başlık değil.
            if ($read === null || $read[1] !== strlen($keyPart)) {
                $this->malformed($line, 'Malformed quoted key in header');

                return false;
            }

            return ValueParser::key($keyPart, $line);
        }

        if ($keyPart !== rtrim($keyPart, " \t")) {
            $this->malformed($line, 'Whitespace is not allowed between a key and its bracket segment');

            return false;
        }

        return $keyPart;
    }

    /**
     * @return array{0: list<Field>, 1: int}|null
     */
    private function parseFieldList(string $content, int $position, string $delimiter, ?int $line): ?array
    {
        $position++; // '{'
        $length = strlen($content);
        $fields = [];

        while (true) {
            $char = $content[$position] ?? '';

            if ($char === '') {
                return null; // unmatched brace
            }

            if ($char === '}') {
                // Her seviyede en az bir alan şart; "{}" ve "alan{}" hatalı (SPEC §6).
                return $fields === [] ? null : [$fields, $position + 1];
            }

            if ($char === '"') {
                $read = Scanner::readQuoted($content, $position);

                if ($read === null) {
                    return null;
                }

                $name = ValueParser::key($read[0], $line);
                $position = $read[1];
            } else {
                $start = $position;

                while ($position < $length && ! in_array($content[$position], [$delimiter, '{', '}'], true)) {
                    $position++;
                }

                $name = substr($content, $start, $position - $start);

                // Tırnaksız alan adının içinde başka bir ayıraç karakteri
                // varsa başlık ayıracıyla gövde uyuşmuyor demektir (SPEC §14.2).
                if (Scanner::hasForeignDelimiter($name, $delimiter)) {
                    return null;
                }
            }

            $children = null;

            if (($content[$position] ?? '') === '{') {
                $nested = $this->parseFieldList($content, $position, $delimiter, $line);

                if ($nested === null) {
                    return null;
                }

                [$children, $position] = $nested;
            }

            $fields[] = new Field($name, $children);

            $char = $content[$position] ?? '';

            if ($char === $delimiter) {
                $position++;

                continue;
            }

            if ($char === '}') {
                return [$fields, $position + 1];
            }

            return null;
        }
    }

    /**
     * @param list<Field> $fields
     */
    private function assertNoDuplicateFields(array $fields, ?int $line): void
    {
        $seen = [];

        foreach ($fields as $field) {
            if (isset($seen[$field->name])) {
                throw ToonDecodeException::at($line, "Duplicate field name \"{$field->name}\" in header field list");
            }

            $seen[$field->name] = true;

            if (! $field->isLeaf()) {
                // Farklı seviyelerdeki aynı isimler çakışma sayılmaz, o yüzden
                // her seviye kendi içinde ayrı kontrol ediliyor (SPEC §9.3).
                $this->assertNoDuplicateFields($field->children ?? [], $line);
            }
        }
    }

    private function malformed(?int $line, string $message): null
    {
        if ($this->options->strict) {
            throw ToonDecodeException::at($line, $message.' (SPEC §6)');
        }

        return null;
    }
}
