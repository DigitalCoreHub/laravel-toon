<?php

declare(strict_types=1);

namespace DigitalCoreHub\Toon\Decoder;

use DigitalCoreHub\Toon\Exceptions\ToonDecodeException;
use DigitalCoreHub\Toon\Support\DecoderOptions;

/**
 * Turns raw document text into the line sequence the parser works on.
 *
 * Performs, in order: BOM removal, line splitting with CR tolerance, comment
 * stripping, trailing-space removal, and depth computation (SPEC §5.1, §12).
 */
final class Lexer
{
    public function __construct(
        private readonly DecoderOptions $options = new DecoderOptions,
    ) {}

    /**
     * @return list<Line>
     */
    public function tokenize(string $input): array
    {
        if (preg_match('//u', $input) !== 1) {
            throw ToonDecodeException::malformedUtf8();
        }

        // Yalnızca en baştaki BOM işaret sayılır; metnin ortasındaki U+FEFF veri.
        if (str_starts_with($input, "\u{FEFF}")) {
            $input = substr($input, 3);
        }

        $lines = [];
        $number = 0;

        foreach (explode("\n", $input) as $raw) {
            $number++;

            // CR yalnızca satır sonundaysa satır sonlandırıcının parçası;
            // satırın ortasındaki CR veridir (SPEC §12).
            if (str_ends_with($raw, "\r")) {
                $raw = substr($raw, 0, -1);
            }

            if ($this->isComment($raw)) {
                continue;
            }

            $raw = rtrim($raw, ' ');
            $indent = strlen($raw) - strlen(ltrim($raw, " \t"));
            $content = substr($raw, $indent);

            if ($content === '') {
                $lines[] = new Line($number, '', $indent, 0, true);

                continue;
            }

            $lines[] = new Line($number, $content, $indent, $this->depth(substr($raw, 0, $indent), $number), false);
        }

        return $lines;
    }

    /**
     * A comment line is one whose first non-space character is "#". A tab in
     * the leading whitespace disqualifies it (SPEC §5.1).
     */
    private function isComment(string $raw): bool
    {
        $trimmed = ltrim($raw, ' ');

        return str_starts_with($trimmed, '#');
    }

    /**
     * Depth of a line from its leading whitespace run.
     *
     * Documented tab policy (SPEC §12 requires implementations to state one):
     * tabs in indentation are an error in strict mode; in non-strict mode each
     * leading tab counts as exactly one level and any remaining spaces
     * contribute floor(spaces / indentSize).
     */
    private function depth(string $leading, int $number): int
    {
        $tabs = substr_count($leading, "\t");

        if ($tabs > 0) {
            if ($this->options->strict) {
                throw ToonDecodeException::at($number, 'Tabs must not be used for indentation (SPEC §12)');
            }

            return $tabs + intdiv(strlen($leading) - $tabs, $this->options->indentSize);
        }

        $indent = strlen($leading);

        if ($this->options->strict && $indent % $this->options->indentSize !== 0) {
            throw ToonDecodeException::at($number, sprintf(
                'Indentation of %d space(s) is not a multiple of the configured indent size (%d)',
                $indent,
                $this->options->indentSize,
            ));
        }

        // Gevşek modda artan boşluklar yutulur (SPEC §12 floor kuralı).
        return intdiv($indent, $this->options->indentSize);
    }
}
