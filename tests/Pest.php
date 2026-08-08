<?php

declare(strict_types=1);

use DigitalCoreHub\Toon\Tests\TestCase;

pest()->extend(TestCase::class)->in('Feature');

/**
 * Load one of the vendored specification fixture files.
 *
 * @return list<array{0: string, 1: object}> Test name and case, ready to use
 *                                           as a Pest dataset.
 */
function specFixture(string $category, string $file): array
{
    $path = __DIR__."/Fixtures/spec/{$category}/{$file}.json";
    $fixture = json_decode((string) file_get_contents($path), false, 512, JSON_THROW_ON_ERROR);

    $cases = [];

    foreach ($fixture->tests as $index => $case) {
        // Fixture adları düz metin, kimlik değil — spec değişince yeniden
        // yazılıyorlar. O yüzden anahtara indeksi de koyuyoruz.
        $cases["{$file} #{$index}: {$case->name}"] = [$case];
    }

    return $cases;
}

/**
 * Every fixture file in a category, flattened into a single dataset.
 *
 * @return array<string, array{0: object}>
 */
function specFixtures(string $category): array
{
    $cases = [];

    foreach (glob(__DIR__."/Fixtures/spec/{$category}/*.json") ?: [] as $path) {
        $cases += specFixture($category, basename($path, '.json'));
    }

    return $cases;
}

/**
 * Compare two decoded values under the spec's JSON-model equality: numbers
 * compare by mathematical value, so 1 and 1.0 are equal (SPEC §2).
 */
function jsonModelEquals(mixed $a, mixed $b): bool
{
    return json_encode(canonicalizeJsonModel($a)) === json_encode(canonicalizeJsonModel($b));
}

function canonicalizeJsonModel(mixed $value): mixed
{
    if ($value instanceof stdClass) {
        $out = [];

        foreach (get_object_vars($value) as $key => $item) {
            $out[(string) $key] = canonicalizeJsonModel($item);
        }

        // Boş obje ile boş diziyi json_encode aynı "[]" olarak yazacağı için
        // objeleri sarmalayıp ayırt edilebilir tutuyoruz.
        return ['__object' => $out];
    }

    if (is_array($value)) {
        return array_map(canonicalizeJsonModel(...), $value);
    }

    if (is_float($value) && is_finite($value) && floor($value) === $value && abs($value) < 1e15) {
        return (int) $value;
    }

    return $value;
}
