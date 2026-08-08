<?php

declare(strict_types=1);

use DigitalCoreHub\Toon\Decoder\Decoder;
use DigitalCoreHub\Toon\Encoder\Encoder;
use DigitalCoreHub\Toon\Support\DecoderOptions;
use DigitalCoreHub\Toon\Support\Delimiter;
use DigitalCoreHub\Toon\Support\EncoderOptions;
use DigitalCoreHub\Toon\Support\Normalizer;

/**
 * The 0.x format lost data on several shapes — nested arrays inside table rows
 * were silently dropped, and any string that looked like a number, a boolean or
 * null came back with the wrong type. These tests exist so that class of bug
 * cannot come back unnoticed.
 */
function roundTrip(mixed $value, ?EncoderOptions $encoderOptions = null): mixed
{
    $toon = (new Encoder($encoderOptions ?? new EncoderOptions))->encode($value);

    return (new Decoder(new DecoderOptions(
        indentSize: $encoderOptions?->indentSize ?? 2,
        associative: false,
    )))->decode($toon);
}

/**
 * A round trip is only expected to reproduce the *normalized* input: a PHP
 * associative array is a JSON object, so it legitimately comes back as
 * stdClass rather than as an array.
 */
function survivesRoundTrip(mixed $value, ?EncoderOptions $encoderOptions = null): bool
{
    return jsonModelEquals(
        roundTrip($value, $encoderOptions),
        (new Normalizer)->normalize($value),
    );
}

dataset('tricky values', [
    'empty object' => [new stdClass],
    'empty array' => [[]],
    'null' => [null],
    'false' => [false],
    'zero' => [0],
    'negative zero float' => [-0.0],
    'string "true"' => ['true'],
    'string "null"' => ['null'],
    'string "42"' => ['42'],
    'string "05"' => ['05'],
    'string "-1.5e3"' => ['-1.5e3'],
    'empty string' => [''],
    'padded string' => ['  padded  '],
    'leading hyphen' => ['-dash'],
    'leading hash' => ['#hash'],
    'contains comma' => ['a,b'],
    'contains colon' => ['key: value'],
    'contains quote' => ['say "hi"'],
    'contains backslash' => ['C:\\path\\file'],
    'contains newline' => ["line\nbreak"],
    'contains tab' => ["col\tumn"],
    'contains braces' => ['{not a header}'],
    'unicode' => ['şğüöç ĞÜÖÇİ'],
    'emoji' => ['🎉 party 🇹🇷'],
    'big float' => [1.7976931348623157e308],
    'tiny float' => [5.0e-324],
    'float needing exponent' => [1.0e-7],
    'float at canonical edge' => [1.0e-6],
    'float above canonical range' => [1.0e21],
    'nested empties' => [['a' => [], 'b' => new stdClass, 'c' => [[]]]],
]);

it('round-trips tricky values', function (mixed $value): void {
    expect(survivesRoundTrip($value))->toBeTrue();
})->with('tricky values');

it('round-trips tricky values inside a table row', function (mixed $value): void {
    // Tablo hücreleri en dar bağlam: hem aktif ayıraç hem satır genişliği
    // burada devreye giriyor, tırnaklama hatası ilk burada patlar.
    $subject = [(object) ['id' => 1, 'value' => $value], (object) ['id' => 2, 'value' => $value]];

    expect(survivesRoundTrip($subject))->toBeTrue();
})->with('tricky values');

it('round-trips tricky values under every delimiter', function (Delimiter $delimiter): void {
    $subject = (object) [
        'rows' => [
            (object) ['a' => 'x,y', 'b' => "p\tq", 'c' => 'm|n'],
            (object) ['a' => 'plain', 'b' => '', 'c' => '-'],
        ],
        'tags' => ['a,b', "c\td", 'e|f'],
    ];

    expect(survivesRoundTrip($subject, new EncoderOptions(delimiter: $delimiter)))->toBeTrue();
})->with([
    'comma' => [Delimiter::Comma],
    'tab' => [Delimiter::Tab],
    'pipe' => [Delimiter::Pipe],
]);

it('round-trips under every supported indent size', function (int $indent): void {
    $subject = (object) [
        'meta' => (object) ['nested' => (object) ['deep' => true]],
        'items' => [
            (object) ['id' => 1, 'tags' => ['a', 'b']],
            (object) ['id' => 2, 'tags' => []],
        ],
    ];

    expect(survivesRoundTrip($subject, new EncoderOptions(indentSize: $indent)))->toBeTrue();
})->with([1, 2, 3, 4, 8]);

it('preserves nested arrays inside arrays of objects', function (): void {
    // 0.x bu şekli sessizce düşürüyordu: satır içindeki iç içe blok
    // "for now, skip nested blocks in value rows" diye atlanıyordu.
    $subject = [
        (object) ['id' => 1, 'tags' => ['a', 'b'], 'meta' => (object) ['x' => 1]],
        (object) ['id' => 2, 'tags' => [], 'meta' => (object) ['x' => 2]],
    ];

    expect(survivesRoundTrip($subject))->toBeTrue();
});

it('round-trips deeply nested structures', function (): void {
    $value = 'leaf';

    for ($i = 0; $i < 40; $i++) {
        $value = (object) ['level'.$i => $value];
    }

    expect(survivesRoundTrip($value))->toBeTrue();
});

it('round-trips a pseudo-random corpus', function (): void {
    mt_srand(20260808);

    $failures = [];

    for ($i = 0; $i < 750; $i++) {
        $value = randomJsonValue();

        try {
            if (! survivesRoundTrip($value)) {
                $failures[] = json_encode($value);
            }
        } catch (Throwable $e) {
            $failures[] = json_encode($value).' => '.$e->getMessage();
        }
    }

    expect($failures)->toBe([]);
});

function randomJsonValue(int $depth = 0): mixed
{
    $choice = $depth >= 3 ? mt_rand(0, 4) : mt_rand(0, 8);

    return match ($choice) {
        0 => null,
        1 => (bool) mt_rand(0, 1),
        2 => mt_rand(-100_000, 100_000),
        3 => round(mt_rand(-100_000, 100_000) / 7, 6),
        4 => [
            '', 'plain', 'a b', 'şğüö 🎉', 'has,comma', 'has"quote', 'has\\slash',
            '-dash', '#hash', 'true', 'null', '42', '  pad  ', "tab\there", "nl\nhere", 'a:b', '[]', '{}',
        ][mt_rand(0, 17)],
        5 => array_map(static fn (): mixed => randomJsonValue($depth + 1), range(0, mt_rand(0, 3))),
        6 => randomObject($depth),
        7 => array_map(
            static fn (): stdClass => (object) ['id' => mt_rand(1, 99), 'name' => 'n'.mt_rand(1, 99)],
            range(0, mt_rand(0, 4)),
        ),
        default => (object) [
            'alpha' => (object) ['x' => mt_rand(1, 9), 'y' => 'v'],
            'beta' => (object) ['x' => mt_rand(1, 9), 'y' => 'w'],
        ],
    };
}

function randomObject(int $depth): stdClass
{
    $object = new stdClass;

    foreach (range(0, mt_rand(0, 3)) as $i) {
        $object->{"k{$i}"} = randomJsonValue($depth + 1);
    }

    return $object;
}
