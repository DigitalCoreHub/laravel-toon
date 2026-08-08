<?php

declare(strict_types=1);

namespace DigitalCoreHub\Toon\Decoder;

use DigitalCoreHub\Toon\Exceptions\ToonDecodeException;

/**
 * Token-level decoding: primitives, quoted strings and keys
 * (SPEC §4, §7.1, §7.4).
 */
final class ValueParser
{
    /**
     * The complete set of unquoted tokens that decode as numbers.
     *
     * This is deliberately narrower than PHP's own numeric handling: leading
     * zeros, "+5", ".5", "1.", "0x10", "1_000", "NaN" and "Infinity" are all
     * strings in TOON. Delegating to is_numeric() here would silently break
     * conformance, which is why the grammar is spelled out.
     */
    private const NUMBER = '/^-?(?:0|[1-9][0-9]*)(?:\.[0-9]+)?(?:[eE][+-]?[0-9]+)?$/';

    /**
     * Decode a value token that has already been trimmed of U+0020.
     */
    public static function value(string $token, ?int $line = null): mixed
    {
        if (str_starts_with($token, '"')) {
            return self::unquote($token, $line);
        }

        return match (true) {
            $token === 'true' => true,
            $token === 'false' => false,
            $token === 'null' => null,
            preg_match(self::NUMBER, $token) === 1 => self::number($token),
            default => $token,
        };
    }

    /**
     * Decode a key token. Unquoted keys are taken literally, whatever they
     * look like — SPEC §7.3 constrains encoders, not decoders (SPEC §7.4).
     */
    public static function key(string $token, ?int $line = null): string
    {
        if ($token === '') {
            throw ToonDecodeException::at($line, 'Empty key');
        }

        return str_starts_with($token, '"') ? self::unquote($token, $line) : $token;
    }

    private static function number(string $token): int|float
    {
        if (str_contains($token, '.') || str_contains($token, 'e') || str_contains($token, 'E')) {
            return (float) $token;
        }

        // "-0" sayısal olarak sıfır ama metin gösterimi "0" olduğu için
        // aşağıdaki taşma kontrolüne yanlışlıkla takılıyordu. Baştaki sıfırlar
        // dilbilgisi tarafından zaten elendiği için kanonik olmayan tek tam
        // sayı biçimi bu, o yüzden burada ayıklamak yeterli (SPEC §4).
        if ($token === '-0') {
            return 0;
        }

        // PHP int aralığını aşan tam sayılar float'a düşüyor; bu json_decode'un
        // varsayılan davranışıyla aynı ve README'de "numeric domain" başlığında
        // açıkça belgeleniyor (SPEC §4 belgeleme şartı).
        $int = (int) $token;

        return (string) $int === $token ? $int : (float) $token;
    }

    /**
     * Unescape a quoted token, enforcing the SPEC §7.1 decoder column.
     */
    private static function unquote(string $token, ?int $line): string
    {
        $length = strlen($token);

        // Kapanış tırnağı token'ın son karakteri olmak zorunda; sonrasında bir
        // şey varsa hata (SPEC §7.4 quoted-token boundary).
        if ($length < 2 || ! str_ends_with($token, '"') || ! self::closesAtEnd($token)) {
            throw ToonDecodeException::at($line, "Unterminated or malformed quoted token: {$token}");
        }

        $body = substr($token, 1, -1);
        $out = '';

        for ($i = 0; $i < strlen($body); $i++) {
            $char = $body[$i];

            if ($char !== '\\') {
                $out .= $char;

                continue;
            }

            $next = $body[++$i] ?? '';

            $out .= match ($next) {
                '\\' => '\\',
                '"' => '"',
                'n' => "\n",
                'r' => "\r",
                't' => "\t",
                'u' => self::unicodeEscape($body, $i, $line),
                default => throw ToonDecodeException::at($line, "Invalid escape sequence \\{$next} in quoted token"),
            };

            if ($next === 'u') {
                $i += 4;
            }
        }

        return $out;
    }

    /**
     * True when the token's only unescaped closing quote is its last character.
     */
    private static function closesAtEnd(string $token): bool
    {
        $read = Scanner::readQuoted($token, 0);

        return $read !== null && $read[1] === strlen($token);
    }

    private static function unicodeEscape(string $body, int $position, ?int $line): string
    {
        $hex = substr($body, $position + 1, 4);

        if (strlen($hex) !== 4 || preg_match('/^[0-9a-fA-F]{4}$/', $hex) !== 1) {
            throw ToonDecodeException::at($line, '\\u escape must be followed by exactly four hex digits');
        }

        $code = (int) hexdec($hex);

        // Yalnız kalmış vekil (surrogate) kod noktaları TOON'da temsil
        // edilemiyor; çiftler bile reddediliyor, ek düzlem karakterleri
        // doğrudan UTF-8 olarak yazılmalı (SPEC §7.1).
        if ($code >= 0xD800 && $code <= 0xDFFF) {
            throw ToonDecodeException::at($line, sprintf('Surrogate escape \\u%04X is not representable in TOON', $code));
        }

        return self::toUtf8($code);
    }

    private static function toUtf8(int $code): string
    {
        return match (true) {
            $code < 0x80 => chr($code),
            $code < 0x800 => chr(0xC0 | $code >> 6).chr(0x80 | $code & 0x3F),
            default => chr(0xE0 | $code >> 12).chr(0x80 | ($code >> 6) & 0x3F).chr(0x80 | $code & 0x3F),
        };
    }
}
