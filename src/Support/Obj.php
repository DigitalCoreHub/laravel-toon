<?php

declare(strict_types=1);

namespace DigitalCoreHub\Toon\Support;

use stdClass;

/**
 * Helpers for the normalized JSON-object representation.
 *
 * The encoder and decoder model a JSON object as a {@see stdClass} and a JSON
 * array as a PHP list. Using stdClass rather than an associative array keeps
 * the two shapes distinguishable when they are empty — `[]` is unambiguously
 * an empty array and `new stdClass` unambiguously an empty object — which a
 * PHP array cannot express (SPEC §8, §9.1).
 */
final class Obj
{
    /**
     * Ordered key/value pairs of an object, with keys normalized back to strings.
     *
     * PHP casts integer-like property names to integers when an object is
     * converted from an array, so every key is cast back to string here.
     *
     * @return list<array{0: string, 1: mixed}>
     */
    public static function entries(stdClass $object): array
    {
        $entries = [];

        foreach (get_object_vars($object) as $key => $value) {
            $entries[] = [(string) $key, $value];
        }

        return $entries;
    }

    public static function get(stdClass $object, string $key): mixed
    {
        return $object->{$key} ?? null;
    }

    public static function isEmpty(stdClass $object): bool
    {
        return get_object_vars($object) === [];
    }

    /**
     * Build an object from ordered key/value pairs.
     *
     * @param list<array{0: string, 1: mixed}> $entries
     */
    public static function fromEntries(array $entries): stdClass
    {
        $object = new stdClass;

        foreach ($entries as [$key, $value]) {
            $object->{$key} = $value;
        }

        return $object;
    }
}
