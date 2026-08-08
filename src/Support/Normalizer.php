<?php

declare(strict_types=1);

namespace DigitalCoreHub\Toon\Support;

use BackedEnum;
use DateTimeInterface;
use DigitalCoreHub\Toon\Exceptions\ToonEncodeException;
use Illuminate\Contracts\Support\Arrayable;
use Illuminate\Contracts\Support\Jsonable;
use JsonSerializable;
use stdClass;
use Stringable;
use Traversable;
use UnitEnum;

/**
 * Host-type normalization (SPEC §3).
 *
 * Reduces any PHP value to the JSON data model the encoder understands:
 * null, bool, int, float, string, a PHP list (JSON array), or a stdClass
 * (JSON object).
 *
 * The array/object split follows PHP's own json_encode() convention: a list
 * is an array, any other array is an object, and `[]` is therefore an empty
 * array. Pass `new stdClass` (or `(object) []`) when you mean an empty object.
 */
final class Normalizer
{
    public function __construct(
        private readonly int $maxDepth = 512,
    ) {}

    public function normalize(mixed $value, int $depth = 0): mixed
    {
        if ($depth > $this->maxDepth) {
            throw ToonEncodeException::maxDepthExceeded($this->maxDepth);
        }

        return match (true) {
            $value === null, is_bool($value), is_int($value), is_string($value) => $value,
            // NaN ve ±Infinity JSON'da karşılığı olmadığı için null'a düşüyor (SPEC §3).
            is_float($value) => is_finite($value) ? $value : null,
            is_array($value) => $this->normalizeArray($value, $depth),
            is_object($value) => $this->normalizeObject($value, $depth),
            default => throw ToonEncodeException::unsupportedType($value),
        };
    }

    /**
     * @param array<array-key, mixed> $value
     * @return list<mixed>|stdClass
     */
    private function normalizeArray(array $value, int $depth): array|stdClass
    {
        if (array_is_list($value)) {
            return array_map(fn (mixed $item): mixed => $this->normalize($item, $depth + 1), $value);
        }

        $object = new stdClass;

        foreach ($value as $key => $item) {
            // PHP "1" gibi sayısal string key'leri sessizce int'e çeviriyor.
            // Burada string'e geri döndürmezsek anahtar sırası ve tipi bozulur.
            $object->{(string) $key} = $this->normalize($item, $depth + 1);
        }

        return $object;
    }

    private function normalizeObject(object $value, int $depth): mixed
    {
        // Sıralama kasıtlı: önce dilin kendi serileştirme kancaları (SPEC §3
        // bunlara öncelik verilmesini öneriyor), sonra Laravel sözleşmeleri,
        // en sonda kaba public-property dökümü.
        return match (true) {
            $value instanceof stdClass => $this->normalizeStdClass($value, $depth),
            $value instanceof BackedEnum => $this->normalize($value->value, $depth),
            $value instanceof UnitEnum => $value->name,
            $value instanceof JsonSerializable => $this->normalize($value->jsonSerialize(), $depth + 1),
            $value instanceof Arrayable => $this->normalize($value->toArray(), $depth + 1),
            $value instanceof Jsonable => $this->normalize($this->fromJson($value->toJson()), $depth + 1),
            // Carbon zaten JsonSerializable, buraya sade DateTimeImmutable düşer.
            $value instanceof DateTimeInterface => $value->format(DateTimeInterface::ATOM),
            $value instanceof Traversable => $this->normalize(iterator_to_array($value), $depth + 1),
            $value instanceof Stringable => (string) $value,
            default => $this->normalizeStdClass((object) get_object_vars($value), $depth),
        };
    }

    private function normalizeStdClass(stdClass $value, int $depth): stdClass
    {
        $object = new stdClass;

        foreach (Obj::entries($value) as [$key, $item]) {
            $object->{$key} = $this->normalize($item, $depth + 1);
        }

        return $object;
    }

    /**
     * Decode a JSON string into the object-preserving shape (objects stay objects).
     */
    public function fromJson(string $json): mixed
    {
        // assoc=false şart: aksi halde {} ile [] ayrımı kayboluyor ve boş
        // objeler boş dizi olarak encode ediliyor.
        $decoded = json_decode($json, false, 512, JSON_BIGINT_AS_STRING);

        if (json_last_error() !== JSON_ERROR_NONE) {
            throw ToonEncodeException::invalidJson(json_last_error_msg());
        }

        return $decoded;
    }
}
