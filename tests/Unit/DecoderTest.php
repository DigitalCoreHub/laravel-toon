<?php

declare(strict_types=1);

use DigitalCoreHub\Toon\Decoder\Decoder;
use DigitalCoreHub\Toon\Exceptions\ToonDecodeException;
use DigitalCoreHub\Toon\Support\DecoderOptions;

function decode(string $toon, ?DecoderOptions $options = null): mixed
{
    return (new Decoder($options ?? new DecoderOptions))->decode($toon);
}

describe('output shaping', function (): void {

    it('returns associative arrays by default', function (): void {
        expect(decode("id: 1\nname: Ada"))->toBe(['id' => 1, 'name' => 'Ada']);
    });

    it('returns stdClass when associative is disabled', function (): void {
        expect(decode('a:', new DecoderOptions(associative: false)))
            ->toEqual((object) ['a' => new stdClass]);
    });

    it('materialises prototype-sensitive keys as ordinary entries', function (): void {
        // PHP'de tehlike yok ama spec bunu açıkça şart koşuyor (SPEC §15).
        expect(decode('__proto__: 1'))->toBe(['__proto__' => 1]);
    });

});

describe('strict mode', function (): void {

    it('rejects a declared length that does not match', function (): void {
        expect(fn () => decode('tags[3]: a,b'))->toThrow(ToonDecodeException::class);
    });

    it('rejects a row narrower than the header', function (): void {
        expect(fn () => decode("items[1]{a,b}:\n  1"))->toThrow(ToonDecodeException::class);
    });

    it('rejects duplicate sibling keys', function (): void {
        expect(fn () => decode("a: 1\na: 2"))->toThrow(ToonDecodeException::class);
    });

    it('rejects trailing content after a root array', function (): void {
        expect(fn () => decode("[1]: a\nextra: 1"))->toThrow(ToonDecodeException::class);
    });

    it('rejects tab indentation', function (): void {
        expect(fn () => decode("a:\n\tb: 1"))->toThrow(ToonDecodeException::class);
    });

    it('rejects indentation that is not a multiple of the indent size', function (): void {
        expect(fn () => decode("a:\n   b: 1"))->toThrow(ToonDecodeException::class);
    });

    it('rejects a blank line inside a header span', function (): void {
        expect(fn () => decode("items[2]:\n  - a: 1\n\n  - b: 2"))->toThrow(ToonDecodeException::class);
    });

    it('accepts a blank line between a header and its first row', function (): void {
        expect(decode("items[1]{a}:\n\n  1"))->toBe(['items' => [['a' => 1]]]);
    });

    it('reports the offending line number', function (): void {
        try {
            decode("a: 1\nb: 2\ntags[9]: x");
            $this->fail('expected a decode exception');
        } catch (ToonDecodeException $e) {
            expect($e->sourceLine)->toBe(3)->and($e->getMessage())->toContain('line 3');
        }
    });

});

describe('non-strict mode', function (): void {

    $lax = new DecoderOptions(strict: false);

    it('applies last-write-wins for duplicate keys', function () use ($lax): void {
        expect(decode("a: 1\na: 2", $lax))->toBe(['a' => 2]);
    });

    it('tolerates a length mismatch', function () use ($lax): void {
        expect(decode('tags[3]: a,b', $lax))->toBe(['tags' => ['a', 'b']]);
    });

    it('still rejects a bare token inside a scope', function () use ($lax): void {
        // Skaler satır her modda hata — sessizce yutmak veri kaybı olurdu.
        expect(fn () => decode("k[1]:\n  - x: 1\n  bare", $lax))->toThrow(ToonDecodeException::class);
    });

});

describe('lexical rules', function (): void {

    it('strips a leading byte-order mark', function (): void {
        expect(decode("\u{FEFF}a: 1"))->toBe(['a' => 1]);
    });

    it('accepts CRLF input', function (): void {
        expect(decode("a: 1\r\nb: 2"))->toBe(['a' => 1, 'b' => 2]);
    });

    it('removes full-line comments without affecting scopes', function (): void {
        expect(decode("# leading\nitems[2]{a}:\n  1\n  # between rows\n  2"))
            ->toBe(['items' => [['a' => 1], ['a' => 2]]]);
    });

    it('treats a hash inside a value as data', function (): void {
        expect(decode('note: "#not a comment"'))->toBe(['note' => '#not a comment']);
    });

    it('decodes an empty document as an empty object', function (): void {
        expect(decode("# just a comment\n\n"))->toBe([]);
    });

});

describe('numeric grammar', function (): void {

    it('types unquoted tokens per the spec grammar', function (string $token, mixed $expected): void {
        expect(decode("v: {$token}"))->toBe(['v' => $expected]);
    })->with([
        ['42', 42],
        ['-3.14', -3.14],
        ['1e-6', 1.0e-6],
        ['-1E+03', -1000.0],
        ['-0', 0],
        ['1.5000', 1.5],
        // Aşağıdakiler sayı değil, string: baştaki sıfır, artı işareti,
        // eksik ondalık, alternatif tabanlar (SPEC §4).
        ['05', '05'],
        ['+5', '+5'],
        ['.5', '.5'],
        ['1.', '1.'],
        ['0x10', '0x10'],
        ['1_000', '1_000'],
        ['NaN', 'NaN'],
        ['Infinity', 'Infinity'],
    ]);

    it('keeps quoted numeric-looking tokens as strings', function (): void {
        expect(decode('v: "42"'))->toBe(['v' => '42']);
    });

});

describe('escape handling', function (): void {

    it('rejects unknown escapes', function (): void {
        expect(fn () => decode('v: "bad \\q escape"'))->toThrow(ToonDecodeException::class);
    });

    it('rejects surrogate escapes', function (): void {
        expect(fn () => decode('v: "\\ud800"'))->toThrow(ToonDecodeException::class);
    });

    it('rejects content after a closing quote', function (): void {
        expect(fn () => decode('v: "abc"def'))->toThrow(ToonDecodeException::class);
    });

    it('decodes unicode escapes', function (): void {
        expect(decode('v: "\\u00e7"'))->toBe(['v' => 'ç']);
    });

});

it('guards against unbounded nesting', function (): void {
    $toon = '';

    for ($i = 0; $i < 40; $i++) {
        $toon .= str_repeat(' ', $i * 2)."k{$i}:\n";
    }

    expect(fn () => decode($toon.str_repeat(' ', 80).'leaf: 1', new DecoderOptions(maxDepth: 10)))
        ->toThrow(ToonDecodeException::class);
});
