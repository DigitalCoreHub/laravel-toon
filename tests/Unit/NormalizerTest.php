<?php

declare(strict_types=1);

use DigitalCoreHub\Toon\Exceptions\ToonEncodeException;
use DigitalCoreHub\Toon\Support\Normalizer;
use Illuminate\Contracts\Support\Arrayable;

enum Suit: string
{
    case Hearts = 'hearts';
    case Spades = 'spades';
}

enum Status
{
    case Active;
}

final class Point implements JsonSerializable
{
    public function __construct(private readonly int $x, private readonly int $y) {}

    public function jsonSerialize(): array
    {
        return ['x' => $this->x, 'y' => $this->y];
    }
}

final class Bag implements Arrayable
{
    public function toArray(): array
    {
        return ['items' => ['a', 'b']];
    }
}

final class PlainObject
{
    public string $visible = 'yes';

    private string $hidden = 'no';

    public function hidden(): string
    {
        return $this->hidden;
    }
}

function normalize(mixed $value): mixed
{
    return (new Normalizer)->normalize($value);
}

it('keeps lists as arrays and maps as objects', function (): void {
    expect(normalize(['a', 'b']))->toBe(['a', 'b'])
        ->and(normalize(['k' => 'v']))->toEqual((object) ['k' => 'v']);
});

it('coerces integer-like keys back to strings', function (): void {
    // PHP dizi anahtarı olarak "1" -> int 1 yapıyor; normalize ederken geri
    // string'e çevirmezsek anahtar tipi kayboluyor.
    $normalized = normalize(['1' => 'a', 'b' => 'c']);

    expect(array_keys(get_object_vars($normalized)))->toBe([1, 'b']);
});

it('maps non-finite floats to null', function (): void {
    expect(normalize(NAN))->toBeNull()
        ->and(normalize(INF))->toBeNull()
        ->and(normalize(-INF))->toBeNull();
});

it('unwraps backed and pure enums', function (): void {
    expect(normalize(Suit::Hearts))->toBe('hearts')
        ->and(normalize(Status::Active))->toBe('Active');
});

it('honours JsonSerializable ahead of other hooks', function (): void {
    expect(normalize(new Point(1, 2)))->toEqual((object) ['x' => 1, 'y' => 2]);
});

it('honours Arrayable', function (): void {
    expect(normalize(new Bag))->toEqual((object) ['items' => ['a', 'b']]);
});

it('formats dates as ISO 8601', function (): void {
    expect(normalize(new DateTimeImmutable('2026-08-08T12:30:00+00:00')))
        ->toBe('2026-08-08T12:30:00+00:00');
});

it('reads only public properties of plain objects', function (): void {
    expect(normalize(new PlainObject))->toEqual((object) ['visible' => 'yes']);
});

it('supports Laravel collections', function (): void {
    expect(normalize(collect([['id' => 1], ['id' => 2]])))
        ->toEqual([(object) ['id' => 1], (object) ['id' => 2]]);
});

it('supports generators and other traversables', function (): void {
    $generator = (function (): Generator {
        yield 'a';
        yield 'b';
    })();

    expect(normalize($generator))->toBe(['a', 'b']);
});

it('refuses to recurse forever', function (): void {
    $node = new stdClass;
    $node->self = $node;

    expect(fn () => (new Normalizer(8))->normalize($node))->toThrow(ToonEncodeException::class);
});

it('preserves the object/array distinction when decoding JSON', function (): void {
    $value = (new Normalizer)->fromJson('{"obj":{},"arr":[]}');

    expect($value->obj)->toEqual(new stdClass)->and($value->arr)->toBe([]);
});

it('rejects invalid JSON strings', function (): void {
    expect(fn () => (new Normalizer)->fromJson('{oops'))->toThrow(ToonEncodeException::class);
});
