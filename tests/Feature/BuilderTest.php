<?php

declare(strict_types=1);

use DigitalCoreHub\Toon\Exceptions\ToonEncodeException;
use DigitalCoreHub\Toon\Facades\Toon;
use DigitalCoreHub\Toon\Support\Delimiter;

$rows = [
    ['id' => 1, 'name' => 'Ada'],
    ['id' => 2, 'name' => 'Bob'],
];

describe('sources', function () use ($rows): void {

    it('encodes from an array', function () use ($rows): void {
        expect(Toon::fromArray($rows)->encode())->toBe("[2]{id,name}:\n  1,Ada\n  2,Bob");
    });

    it('encodes from a JSON string', function (): void {
        expect(Toon::fromJson('{"id":1}')->encode())->toBe('id: 1');
    });

    it('encodes from any value', function (): void {
        expect(Toon::from(collect(['a' => 1]))->encode())->toBe('a: 1');
    });

    it('decodes from a TOON string', function (): void {
        expect(Toon::fromToon('a: 1')->decode())->toBe(['a' => 1]);
    });

});

describe('options', function () use ($rows): void {

    it('applies indent', function (): void {
        expect(Toon::from(['a' => ['b' => 1]])->indent(4)->encode())->toBe("a:\n    b: 1");
    });

    it('applies each delimiter shortcut', function () use ($rows): void {
        expect(Toon::fromArray($rows)->tabs()->encode())->toContain("\t")
            ->and(Toon::fromArray($rows)->pipes()->encode())->toContain('|')
            ->and(Toon::fromArray($rows)->delimiter(Delimiter::Pipe)->encode())->toContain('|')
            ->and(Toon::fromArray($rows)->delimiter('tab')->encode())->toContain("\t");
    });

    it('relaxes strictness with lax()', function (): void {
        expect(Toon::fromToon('tags[9]: a,b')->lax()->decode())->toBe(['tags' => ['a', 'b']]);
    });

    it('keeps strictness by default', function (): void {
        expect(fn () => Toon::fromToon('tags[9]: a,b')->decode())->toThrow(Exception::class);
    });

    it('returns objects with objects()', function (): void {
        expect(Toon::fromToon('a:')->objects()->decode())->toEqual((object) ['a' => new stdClass]);
    });

    it('re-enables strictness explicitly', function (): void {
        expect(fn () => Toon::fromToon('tags[9]: a,b')->lax()->strict()->decode())->toThrow(Exception::class);
    });

});

describe('terminals', function () use ($rows): void {

    it('casts to a string by encoding', function (): void {
        expect((string) Toon::from(['a' => 1]))->toBe('a: 1');
    });

    it('serialises a decoded document back to JSON', function (): void {
        expect(Toon::fromToon("[2]{id,name}:\n  1,Ada\n  2,Bob")->toJson())
            ->toBe('[{"id":1,"name":"Ada"},{"id":2,"name":"Bob"}]');
    });

    it('serialises an encode source to JSON as well', function () use ($rows): void {
        expect(Toon::fromArray($rows)->toJson())->toContain('"name":"Ada"');
    });

    it('refuses to encode a decode source', function (): void {
        expect(fn () => Toon::fromToon('a: 1')->encode())->toThrow(RuntimeException::class);
    });

    it('refuses to decode an encode source', function (): void {
        expect(fn () => Toon::fromArray([])->decode())->toThrow(RuntimeException::class);
    });

    it('refuses to decode a non-string source', function (): void {
        // fromToon() bir string bekliyor; buraya ancak builder'ı elle bozarak
        // gelinir, ama sessizce yanlış sonuç vermektense patlaması gerekir.
        $builder = Toon::fromToon('a: 1');
        (fn () => $this->source = 123)->call($builder);

        expect(fn () => $builder->decode())->toThrow(ToonEncodeException::class);
    });

});
