<?php

declare(strict_types=1);

namespace DigitalCoreHub\Toon\Decoder;

/**
 * Quote-aware scanning primitives.
 *
 * Every structural decision in TOON — is this colon a key separator, is this
 * comma a delimiter, where does the field list end — has to ignore characters
 * that sit inside a quoted token. These helpers are the single place that
 * knows how to walk a line while tracking quote state.
 */
final class Scanner
{
    /**
     * Position of the first occurrence of $needle that is not inside quotes.
     */
    public static function findUnquoted(string $subject, string $needle, int $from = 0): ?int
    {
        $length = strlen($subject);
        $inQuotes = false;

        for ($i = $from; $i < $length; $i++) {
            $char = $subject[$i];

            if ($inQuotes) {
                // Tırnak içinde ters bölü bir sonraki karakteri yutar; yoksa
                // \" dizisi tırnağı erken kapatıyor sanılır.
                if ($char === '\\') {
                    $i++;

                    continue;
                }

                if ($char === '"') {
                    $inQuotes = false;
                }

                continue;
            }

            if ($char === '"') {
                $inQuotes = true;

                continue;
            }

            if ($char === $needle) {
                return $i;
            }
        }

        return null;
    }

    /**
     * Split on an unquoted delimiter, preserving empty tokens and trimming
     * only U+0020 around each one (SPEC §11.2, §12).
     *
     * @return list<string>
     */
    public static function split(string $subject, string $delimiter): array
    {
        $tokens = [];
        $current = '';
        $length = strlen($subject);
        $inQuotes = false;

        for ($i = 0; $i < $length; $i++) {
            $char = $subject[$i];

            if ($inQuotes) {
                $current .= $char;

                if ($char === '\\' && $i + 1 < $length) {
                    $current .= $subject[++$i];

                    continue;
                }

                if ($char === '"') {
                    $inQuotes = false;
                }

                continue;
            }

            if ($char === '"') {
                $inQuotes = true;
                $current .= $char;

                continue;
            }

            if ($char === $delimiter) {
                $tokens[] = trim($current, ' ');
                $current = '';

                continue;
            }

            $current .= $char;
        }

        $tokens[] = trim($current, ' ');

        return $tokens;
    }

    /**
     * True when the subject contains an unquoted occurrence of any delimiter
     * character other than the active one — a header delimiter mismatch
     * (SPEC §6, §14.2).
     */
    public static function hasForeignDelimiter(string $subject, string $active): bool
    {
        foreach ([',', "\t", '|'] as $candidate) {
            if ($candidate !== $active && self::findUnquoted($subject, $candidate) !== null) {
                return true;
            }
        }

        return false;
    }

    /**
     * Read a complete quoted token starting at $pos.
     *
     * @return array{0: string, 1: int}|null Raw token (quotes included) and the
     *                                       index just past the closing quote,
     *                                       or null when unterminated.
     */
    public static function readQuoted(string $subject, int $pos): ?array
    {
        $length = strlen($subject);

        if ($pos >= $length || $subject[$pos] !== '"') {
            return null;
        }

        for ($i = $pos + 1; $i < $length; $i++) {
            $char = $subject[$i];

            if ($char === '\\') {
                $i++;

                continue;
            }

            if ($char === '"') {
                return [substr($subject, $pos, $i - $pos + 1), $i + 1];
            }
        }

        return null;
    }
}
