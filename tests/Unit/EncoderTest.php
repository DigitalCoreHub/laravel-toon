<?php

declare(strict_types=1);

use DigitalCoreHub\Toon\Encoder\Encoder;
use DigitalCoreHub\Toon\Encoder\NumberFormatter;
use DigitalCoreHub\Toon\Encoder\Quoter;
use DigitalCoreHub\Toon\Exceptions\ToonEncodeException;
use DigitalCoreHub\Toon\Support\Delimiter;
use DigitalCoreHub\Toon\Support\EncoderOptions;

function encode(mixed $value, ?EncoderOptions $options = null): string
{
    return (new Encoder($options ?? new EncoderOptions))->encode($value);
}

describe('form selection', function (): void {

    it('uses tabular form for uniform objects', function (): void {
        expect(encode([
            (object) ['id' => 1, 'name' => 'Ada'],
            (object) ['id' => 2, 'name' => 'Bob'],
        ]))->toBe("[2]{id,name}:\n  1,Ada\n  2,Bob");
    });

    it('falls back to list form when the objects are not uniform', function (): void {
        expect(encode([
            (object) ['id' => 1],
            (object) ['name' => 'Bob'],
        ]))->toBe("[2]:\n  - id: 1\n  - name: Bob");
    });

    it('falls back to list form when a column mixes null with objects', function (): void {
        // Bir sütun hem primitif hem obje içeriyorsa tüm dizi tabular olamaz.
        expect(encode([
            (object) ['id' => 1, 'meta' => null],
            (object) ['id' => 2, 'meta' => (object) ['x' => 1]],
        ]))->toContain('- id: 1');
    });

    it('collapses nested-uniform columns into nested field groups', function (): void {
        expect(encode([
            (object) ['id' => 1, 'user' => (object) ['name' => 'Ada', 'city' => 'DK']],
            (object) ['id' => 2, 'user' => (object) ['name' => 'Bob', 'city' => 'UK']],
        ]))->toBe("[2]{id,user{name,city}}:\n  1,Ada,DK\n  2,Bob,UK");
    });

    it('uses keyed tabular form for objects of uniform objects', function (): void {
        expect(encode((object) [
            'alice' => (object) ['age' => 30, 'city' => 'Berlin'],
            'bob' => (object) ['age' => 25, 'city' => 'Oslo'],
        ]))->toBe("[2:]{age,city}:\n  alice: 30,Berlin\n  bob: 25,Oslo");
    });

    it('does not use keyed tabular form for a single entry', function (): void {
        expect(encode((object) ['alice' => (object) ['age' => 30]]))->toBe("alice:\n  age: 30");
    });

    it('inlines primitive arrays', function (): void {
        expect(encode((object) ['tags' => ['admin', 'ops']]))->toBe('tags[2]: admin,ops');
    });

    it('distinguishes an empty array from an empty object', function (): void {
        expect(encode((object) ['a' => [], 'b' => new stdClass]))->toBe("a: []\nb:");
    });

    it('emits an empty document for an empty root object', function (): void {
        expect(encode(new stdClass))->toBe('');
    });

    it('emits [] for an empty root array', function (): void {
        expect(encode([]))->toBe('[]');
    });

    it('puts a list item object first field on the hyphen line', function (): void {
        // Dizi değerli sütun tabular biçimi diskalifiye ediyor, liste biçimine
        // düşüyoruz — tam da tire satırı kuralının devreye girdiği yer.
        expect(encode([(object) ['id' => 1, 'tags' => ['a', 'b']]]))
            ->toBe("[1]:\n  - id: 1\n    tags[2]: a,b");
    });

    it('carries a tabular first field on the hyphen line with rows two levels deeper', function (): void {
        expect(encode([
            (object) [
                'rows' => [(object) ['a' => 1], (object) ['a' => 2]],
                'note' => 'x',
            ],
        ]))->toBe("[1]:\n  - rows[2]{a}:\n      1\n      2\n    note: x");
    });

    it('uses a bare hyphen for an empty object list item', function (): void {
        expect(encode([new stdClass, new stdClass]))->toBe("[2]:\n  -\n  -");
    });

});

describe('delimiters', function (): void {

    it('declares the delimiter in every header', function (Delimiter $delimiter, string $symbol): void {
        $toon = encode((object) ['tags' => ['a', 'b']], new EncoderOptions(delimiter: $delimiter));

        expect($toon)->toBe("tags[2{$symbol}]: a{$delimiter->value}b");
    })->with([
        'comma' => [Delimiter::Comma, ''],
        'tab' => [Delimiter::Tab, "\t"],
        'pipe' => [Delimiter::Pipe, '|'],
    ]);

    it('quotes values containing the active delimiter only', function (): void {
        // Pipe aktifken virgül sıradan veri, tırnak gerekmiyor.
        expect(encode((object) ['v' => ['a,b']], new EncoderOptions(delimiter: Delimiter::Pipe)))
            ->toBe('v[1|]: a,b');
    });

});

describe('formatting invariants', function (): void {

    it('never emits trailing whitespace or a trailing newline', function (): void {
        $toon = encode((object) [
            'items' => [(object) ['a' => 1, 'b' => 2]],
            'empty' => new stdClass,
            'list' => [],
        ]);

        expect($toon)->not->toEndWith("\n");

        foreach (explode("\n", $toon) as $line) {
            expect($line)->toBe(rtrim($line, ' '));
        }
    });

    it('uses LF line endings only', function (): void {
        expect(encode((object) ['a' => 1, 'b' => 2]))->not->toContain("\r");
    });

    it('honours the configured indent size', function (): void {
        expect(encode((object) ['a' => (object) ['b' => 1]], new EncoderOptions(indentSize: 4)))
            ->toBe("a:\n    b: 1");
    });

});

describe('numbers', function (): void {

    it('renders canonical decimals', function (int|float $value, string $expected): void {
        expect(NumberFormatter::format($value))->toBe($expected);
    })->with([
        [0, '0'],
        [-0.0, '0'],
        [1.0, '1'],
        [1.5000, '1.5'],
        [1000000.0, '1000000'],
        [0.000001, '0.000001'],
        [1.0e-7, '1e-7'],
        [1.0e21, '1e+21'],
        [1.0e20, '100000000000000000000'],
        [-3.14, '-3.14'],
        [PHP_INT_MAX, (string) PHP_INT_MAX],
    ]);

    it('rejects non-finite floats that were not normalized', function (): void {
        expect(fn () => NumberFormatter::format(NAN))->toThrow(ToonEncodeException::class);
    });

});

describe('quoting', function (): void {

    it('quotes exactly what the specification requires', function (string $value, bool $quoted): void {
        expect(Quoter::needsQuotes($value, ','))->toBe($quoted);
    })->with([
        ['', true],
        [' lead', true],
        ['trail ', true],
        ['true', true],
        ['false', true],
        ['null', true],
        ['42', true],
        ['+1', true],
        ['05', true],
        ['1e-6', true],
        ['a:b', true],
        ['say "hi"', true],
        ['back\\slash', true],
        ['[bracket]', true],
        ['{brace}', true],
        ['a,b', true],
        ['-dash', true],
        ['#hash', true],
        ["ctrl\x01", true],
        ['plain', false],
        ['has internal spaces', false],
        ['şğüö 🎉', false],
        ['a|b', false],
        ["a\tb", true],
    ]);

    it('escapes per the spec escape table', function (): void {
        expect(Quoter::quote("a\\b\"c\nd\re\tf\x01"))->toBe('"a\\\\b\\"c\\nd\\re\\tf\\u0001"');
    });

    it('leaves keys bare only when they match the unquoted-key pattern', function (): void {
        expect(Quoter::key('user_name'))->toBe('user_name')
            ->and(Quoter::key('data.meta'))->toBe('data.meta')
            ->and(Quoter::key('my-key'))->toBe('"my-key"')
            ->and(Quoter::key('2key'))->toBe('"2key"')
            ->and(Quoter::key('şehir'))->toBe('"şehir"');
    });

    it('rejects malformed UTF-8 rather than substituting replacement characters', function (): void {
        expect(fn () => encode((object) ['bad' => "\xC3\x28"]))->toThrow(ToonEncodeException::class);
    });

});
