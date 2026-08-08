<?php

declare(strict_types=1);

namespace DigitalCoreHub\Toon\Encoder;

use DigitalCoreHub\Toon\Exceptions\ToonEncodeException;

/**
 * Encoder-side quoting and escaping (SPEC §7.1 – §7.3).
 */
final class Quoter
{
    /** Keys matching this may be written bare (SPEC §7.3). */
    private const UNQUOTED_KEY = '/^[A-Za-z_][A-Za-z0-9_.]*$/';

    /** A bare token matching this would decode as a number, so quote it (SPEC §7.2). */
    private const NUMERIC_LIKE = '/^[+-]?[0-9]+(?:\.[0-9]+)?(?:e[+-]?[0-9]+)?$/i';

    /**
     * Render a string value, quoting it only when required.
     *
     * @param string $delimiter The delimiter relevant at this position: the
     *                          document delimiter for object field values,
     *                          the active delimiter for cells (SPEC §11.1).
     */
    public static function value(string $value, string $delimiter): string
    {
        self::assertUtf8($value, 'string value');

        return self::needsQuotes($value, $delimiter) ? self::quote($value) : $value;
    }

    /**
     * Render an object key, entry key or header field name (SPEC §7.3).
     */
    public static function key(string $key): string
    {
        self::assertUtf8($key, 'key');

        return preg_match(self::UNQUOTED_KEY, $key) === 1 ? $key : self::quote($key);
    }

    public static function needsQuotes(string $value, string $delimiter): bool
    {
        // Sıra önemli değil ama ucuz kontroller başta olsun diye böyle dizildi.
        return $value === ''
            || $value !== trim($value, " \t")
            || $value === 'true'
            || $value === 'false'
            || $value === 'null'
            || preg_match(self::NUMERIC_LIKE, $value) === 1
            || strpbrk($value, ':"\\[]{}') !== false
            || preg_match('/[\x00-\x1F]/', $value) === 1
            || str_contains($value, $delimiter)
            // Satır başındaki "-" liste elemanı, "#" ise yorum satırı demek;
            // veri bunlarla başlıyorsa mutlaka tırnaklanmalı (SPEC §5.1, §9.4).
            || str_starts_with($value, '-')
            || str_starts_with($value, '#');
    }

    /**
     * Wrap in double quotes, escaping per the SPEC §7.1 encoder column.
     */
    public static function quote(string $value): string
    {
        $out = '';
        $length = strlen($value);

        // Bayt bayt dolaşmak burada güvenli: UTF-8'in devam baytları hep >= 0x80,
        // yani escape ettiğimiz ASCII karakterlerle asla çakışmaz.
        for ($i = 0; $i < $length; $i++) {
            $char = $value[$i];

            $out .= match (true) {
                $char === '\\' => '\\\\',
                $char === '"' => '\\"',
                $char === "\n" => '\\n',
                $char === "\r" => '\\r',
                $char === "\t" => '\\t',
                ord($char) < 0x20 => sprintf('\\u%04x', ord($char)),
                default => $char,
            };
        }

        return '"'.$out.'"';
    }

    private static function assertUtf8(string $value, string $context): void
    {
        // preg_match('//u', ...) geçersiz UTF-8'de false döner. Eşleşen boş
        // desen sayesinde tek işle hem doğrulama hem hız elde ediyoruz.
        if (preg_match('//u', $value) !== 1) {
            throw ToonEncodeException::malformedUtf8($context);
        }
    }
}
