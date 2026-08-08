<?php

declare(strict_types=1);

namespace DigitalCoreHub\Toon\Encoder;

use DigitalCoreHub\Toon\Exceptions\ToonEncodeException;

/**
 * Canonical number rendering (SPEC §2).
 *
 * Finite numbers with n = 0 or 1e-6 <= |n| < 1e21 are emitted in plain decimal
 * form: no exponent, no leading zeros, no trailing fractional zeros, and -0
 * normalized to 0. Outside that window the JSON exponent form is used with a
 * lowercase `e` and an explicit sign, which keeps output byte-for-byte
 * deterministic.
 */
final class NumberFormatter
{
    /** Lower bound of the plain-decimal window (inclusive). */
    private const CANONICAL_MIN = 1.0e-6;

    /** Upper bound of the plain-decimal window (exclusive). */
    private const CANONICAL_MAX = 1.0e21;

    public static function format(int|float $value): string
    {
        if (is_int($value)) {
            return (string) $value;
        }

        // Hacım NaN ve sonsuzluk normalizer'da null'a çevriliyor (SPEC §3),
        // buraya düşüyorsa çağıran taraf normalize etmeyi atlamış demektir.
        if (! is_finite($value)) {
            throw ToonEncodeException::unsupportedType($value);
        }

        // -0.0 da bu dala düşer; spec eksi sıfırı düz 0 olarak istiyor.
        if ($value === 0.0) {
            return '0';
        }

        $negative = $value < 0;
        $absolute = abs($value);

        // json_encode, serialize_precision=-1 sayesinde float'ın en kısa
        // round-trip gösterimini verir. Ama "1.0e-6" gibi bize uymayan bir
        // biçim de üretebiliyor, o yüzden parçalayıp kendimiz kuruyoruz.
        [$digits, $pointPosition] = self::decompose((string) json_encode($absolute));

        if ($digits === '') {
            return '0';
        }

        $sign = $negative ? '-' : '';

        if ($absolute >= self::CANONICAL_MIN && $absolute < self::CANONICAL_MAX) {
            return $sign.self::plain($digits, $pointPosition);
        }

        return $sign.self::scientific($digits, $pointPosition);
    }

    /**
     * Split a JSON number literal into its significant digits and the position
     * of the decimal point, such that value = 0.<digits> * 10^<position>.
     *
     * @return array{0: string, 1: int}
     */
    private static function decompose(string $literal): array
    {
        if (preg_match('/^(\d+)(?:\.(\d+))?(?:[eE]([+-]?\d+))?$/', $literal, $matches) !== 1) {
            throw ToonEncodeException::unsupportedType($literal);
        }

        $integerPart = $matches[1];
        $digits = $integerPart.($matches[2] ?? '');
        $position = strlen($integerPart) + (int) ($matches[3] ?? 0);

        // Baştaki sıfırları atarken ondalık noktayı da aynı miktarda kaydır,
        // yoksa 0.0015 gibi sayılarda değer bozulur.
        $trimmed = ltrim($digits, '0');
        $position -= strlen($digits) - strlen($trimmed);

        return [rtrim($trimmed, '0'), $position];
    }

    /**
     * Plain decimal form, e.g. 1000000 or 0.000001.
     */
    private static function plain(string $digits, int $position): string
    {
        if ($position <= 0) {
            return '0.'.str_repeat('0', -$position).$digits;
        }

        $length = strlen($digits);

        if ($position >= $length) {
            return $digits.str_repeat('0', $position - $length);
        }

        return substr($digits, 0, $position).'.'.substr($digits, $position);
    }

    /**
     * JSON exponent form with lowercase `e` and an explicit sign, e.g. 1e-7.
     */
    private static function scientific(string $digits, int $position): string
    {
        $exponent = $position - 1;
        $mantissa = strlen($digits) === 1
            ? $digits
            : $digits[0].'.'.substr($digits, 1);

        return $mantissa.'e'.($exponent >= 0 ? '+' : '-').abs($exponent);
    }
}
