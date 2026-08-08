<?php

declare(strict_types=1);

namespace DigitalCoreHub\Toon\Console;

/**
 * Syntax highlighting for TOON in a terminal.
 *
 * Emits Symfony Console style tags rather than raw ANSI, so the output still
 * degrades correctly when a command is piped or `--no-ansi` is used.
 */
final class ToonStyler
{
    /** Header line: optional key, bracket segment, optional field list, colon. */
    private const HEADER = '/^(\s*)(-\s)?("(?:[^"\\\\]|\\\\.)*"|[^\[\s]*)(\[[^\]]*\])(\{.*\})?(:)(.*)$/';

    /** Plain key-value line. */
    private const KEY_VALUE = '/^(\s*)(-\s)?("(?:[^"\\\\]|\\\\.)*"|[^:]*?)(:)(\s?)(.*)$/';

    public static function highlight(string $toon): string
    {
        return implode("\n", array_map(
            static fn (string $line): string => self::line($line),
            explode("\n", $toon),
        ));
    }

    private static function line(string $line): string
    {
        if ($line === '' || ltrim($line) === '') {
            return $line;
        }

        if (preg_match(self::HEADER, $line, $m) === 1) {
            return $m[1]
                .self::tag($m[2], 'fg=gray')
                .self::tag($m[3], 'fg=cyan;options=bold')
                .self::tag($m[4], 'fg=yellow')
                .self::tag($m[5], 'fg=magenta')
                .self::tag($m[6], 'fg=gray')
                .self::values($m[7]);
        }

        if (preg_match(self::KEY_VALUE, $line, $m) === 1) {
            return $m[1]
                .self::tag($m[2], 'fg=gray')
                .self::tag($m[3], 'fg=cyan')
                .self::tag($m[4], 'fg=gray')
                .$m[5]
                .self::values($m[6]);
        }

        return self::values($line);
    }

    /**
     * Colour a delimiter-separated run of primitives. Splitting naively on the
     * comma is fine here: worst case a quoted string containing one gets two
     * colours instead of one, and nothing about the text itself changes.
     */
    private static function values(string $text): string
    {
        if (trim($text) === '') {
            return $text;
        }

        // Girintinin tamamını olduğu gibi taşımak zorundayız: TOON'da boşluk
        // anlamlı, tek boşluğa indirmek satırları hizasız gösterir.
        $indent = substr($text, 0, strlen($text) - strlen(ltrim($text, ' ')));

        return $indent.implode(',', array_map(
            static fn (string $token): string => self::value($token),
            explode(',', substr($text, strlen($indent))),
        ));
    }

    private static function value(string $token): string
    {
        $trimmed = trim($token);

        $style = match (true) {
            $trimmed === 'true', $trimmed === 'false' => 'fg=magenta',
            $trimmed === 'null' => 'fg=red',
            preg_match('/^-?[0-9]/', $trimmed) === 1 => 'fg=yellow',
            str_starts_with($trimmed, '"') => 'fg=green',
            default => 'fg=default',
        };

        return self::tag($token, $style);
    }

    private static function tag(string $text, string $style): string
    {
        if ($text === '' || $style === 'fg=default') {
            return $text;
        }

        return "<{$style}>".str_replace(['<', '>'], ['\\<', '>'], $text).'</>';
    }
}
