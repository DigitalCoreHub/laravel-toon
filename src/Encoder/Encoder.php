<?php

declare(strict_types=1);

namespace DigitalCoreHub\Toon\Encoder;

use DigitalCoreHub\Toon\Exceptions\ToonEncodeException;
use DigitalCoreHub\Toon\Support\EncoderOptions;
use DigitalCoreHub\Toon\Support\Field;
use DigitalCoreHub\Toon\Support\Normalizer;
use DigitalCoreHub\Toon\Support\Obj;
use stdClass;

/**
 * A conforming TOON encoder (SPEC v4.1 §13.1).
 *
 * The encoder never chooses a form by preference: the rendering of every value
 * follows from its shape and its position, per SPEC §9. Output is UTF-8 with
 * LF line endings, no trailing spaces and no trailing newline (SPEC §12).
 */
final class Encoder
{
    /** The literal delimiter character used to join values. */
    private readonly string $delimiter;

    /** What the delimiter looks like inside a header's bracket segment. */
    private readonly string $delimiterSymbol;

    public function __construct(
        private readonly EncoderOptions $options = new EncoderOptions,
        private readonly Normalizer $normalizer = new Normalizer,
    ) {
        $this->delimiter = $this->options->delimiter->value;
        $this->delimiterSymbol = $this->options->delimiter->headerSymbol();
    }

    public function encode(mixed $value): string
    {
        $lines = [];
        $this->writeRoot($this->normalizer->normalize($value), $lines);

        return implode("\n", $lines);
    }

    // ---------------------------------------------------------------------
    // Root form (SPEC §5)
    // ---------------------------------------------------------------------

    /**
     * @param list<string> $lines
     */
    private function writeRoot(mixed $value, array &$lines): void
    {
        if (is_array($value)) {
            // Kök dizide boş hâlin yazımı "[]"; "[0]:" eski biçim, artık
            // üretilmiyor ama decoder tarafında hâlâ kabul ediliyor (SPEC §9.1).
            if ($value === []) {
                $lines[] = '[]';

                return;
            }

            $this->writeArray(null, $value, 0, $lines);

            return;
        }

        if ($value instanceof stdClass) {
            $entries = Obj::entries($value);

            // Kökteki boş obje = boş doküman. Tek satır bile yazmıyoruz (SPEC §8).
            if ($entries === []) {
                return;
            }

            if (($fields = $this->keyedTabularFields($entries)) !== null) {
                $this->writeKeyedTabular(null, $entries, $fields, 0, $lines);

                return;
            }

            $this->writeObject($entries, 0, $lines);

            return;
        }

        $lines[] = $this->scalar($value);
    }

    // ---------------------------------------------------------------------
    // Objects (SPEC §8)
    // ---------------------------------------------------------------------

    /**
     * @param list<array{0: string, 1: mixed}> $entries
     * @param list<string> $lines
     */
    private function writeObject(array $entries, int $depth, array &$lines): void
    {
        foreach ($entries as [$key, $value]) {
            $this->writeField($key, $value, $depth, $lines);
        }
    }

    /**
     * @param list<string> $lines
     */
    private function writeField(string $key, mixed $value, int $depth, array &$lines): void
    {
        $indent = $this->options->indent($depth);
        $encodedKey = Quoter::key($key);

        if (is_array($value)) {
            if ($value === []) {
                $lines[] = $indent.$encodedKey.': []';

                return;
            }

            $this->writeArray($encodedKey, $value, $depth, $lines);

            return;
        }

        if ($value instanceof stdClass) {
            $entries = Obj::entries($value);

            // Boş obje sadece "key:" — bilerek "[]" değil, yoksa decode
            // ederken boş dizi ile karışır (SPEC §8).
            if ($entries === []) {
                $lines[] = $indent.$encodedKey.':';

                return;
            }

            if (($fields = $this->keyedTabularFields($entries)) !== null) {
                $this->writeKeyedTabular($encodedKey, $entries, $fields, $depth, $lines);

                return;
            }

            $lines[] = $indent.$encodedKey.':';
            $this->writeObject($entries, $depth + 1, $lines);

            return;
        }

        $lines[] = $indent.$encodedKey.': '.$this->scalar($value);
    }

    // ---------------------------------------------------------------------
    // Arrays (SPEC §9)
    // ---------------------------------------------------------------------

    /**
     * @param string|null $key Already-encoded key, or null for a keyless (root) header.
     * @param array<array-key, mixed> $array
     * @param list<string> $lines
     * @param bool $allowTabular False inside a list item, where a keyless
     *                           fields-bearing header is illegal (SPEC §9.4).
     */
    private function writeArray(?string $key, array $array, int $depth, array &$lines, bool $allowTabular = true): void
    {
        $indent = $this->options->indent($depth);
        $header = ($key ?? '').'['.count($array).$this->delimiterSymbol.']';

        // Yalnızca liste elemanı konumundan boş dizi gelebilir; alan ve kök
        // konumları boşu zaten "key: []" / "[]" olarak yazıp buraya uğramıyor.
        if ($array === []) {
            $lines[] = $indent.$header.':';

            return;
        }

        if ($this->allPrimitive($array)) {
            $cells = array_map(fn (mixed $item): string => $this->scalar($item), $array);
            $lines[] = $indent.$header.': '.implode($this->delimiter, $cells);

            return;
        }

        if ($allowTabular && ($fields = $this->tabularFields($array)) !== null) {
            $lines[] = $indent.$header.'{'.$this->renderFields($fields).'}:';

            foreach ($array as $element) {
                /** @var stdClass $element */
                $lines[] = $this->options->indent($depth + 1)
                    .implode($this->delimiter, $this->rowCells($element, $fields));
            }

            return;
        }

        $lines[] = $indent.$header.':';

        foreach ($array as $element) {
            $this->writeListItem($element, $depth + 1, $lines);
        }
    }

    /**
     * Render one element of an array in list form (SPEC §9.4, §10).
     *
     * @param list<string> $lines
     */
    private function writeListItem(mixed $item, int $depth, array &$lines): void
    {
        if (is_array($item)) {
            // İç içe dizi tire satırının kendisidir: anahtarsız başlık yazılır
            // ve elemanları bir alt seviyeye iner. Tabular biçim burada yasak,
            // çünkü anahtarsız alan listeli başlık sadece kökte geçerli (SPEC §6).
            $sub = [];
            $this->writeArray(null, $item, $depth, $sub, allowTabular: false);
            $this->emitWithHyphen($sub, $depth, $depth, $lines);

            return;
        }

        if (! $item instanceof stdClass) {
            $lines[] = $this->options->indent($depth).'- '.$this->scalar($item);

            return;
        }

        $entries = Obj::entries($item);

        // Boş obje liste elemanı: yalnızca tire, arkasında boşluk bile yok (SPEC §10).
        if ($entries === []) {
            $lines[] = $this->options->indent($depth).'-';

            return;
        }

        // İlk alan tire satırına biner ve mantıken depth+1'de durur; açtığı
        // kapsam depth+2'ye iner. Kalan alanlar depth+1'de kardeş olur (SPEC §10).
        [$firstKey, $firstValue] = $entries[0];

        $sub = [];
        $this->writeField($firstKey, $firstValue, $depth + 1, $sub);
        $this->emitWithHyphen($sub, $depth, $depth + 1, $lines);

        foreach (array_slice($entries, 1) as [$key, $value]) {
            $this->writeField($key, $value, $depth + 1, $lines);
        }
    }

    /**
     * Move a rendered block onto a list-item hyphen line.
     *
     * @param list<string> $block Lines already rendered at $blockDepth.
     * @param list<string> $lines
     */
    private function emitWithHyphen(array $block, int $itemDepth, int $blockDepth, array &$lines): void
    {
        // Blok doğru derinlikte üretildi; sadece ilk satırın girintisini söküp
        // yerine tireyi koyuyoruz. Alt satırlar zaten doğru yerde olduğu için
        // indentSize 2'den farklı olsa da hizalama bozulmuyor.
        $first = array_shift($block);

        if ($first === null) {
            throw ToonEncodeException::unsupportedType($block);
        }

        $lines[] = $this->options->indent($itemDepth).'- '.substr($first, $blockDepth * $this->options->indentSize);

        foreach ($block as $line) {
            $lines[] = $line;
        }
    }

    // ---------------------------------------------------------------------
    // Keyed tabular objects (SPEC §9.5)
    // ---------------------------------------------------------------------

    /**
     * @param list<array{0: string, 1: mixed}> $entries
     * @param list<Field> $fields
     * @param list<string> $lines
     */
    private function writeKeyedTabular(?string $key, array $entries, array $fields, int $depth, array &$lines): void
    {
        $lines[] = $this->options->indent($depth)
            .($key ?? '')
            .'['.count($entries).':'.$this->delimiterSymbol.']'
            .'{'.$this->renderFields($fields).'}:';

        foreach ($entries as [$entryKey, $entryValue]) {
            /** @var stdClass $entryValue */
            $lines[] = $this->options->indent($depth + 1)
                .Quoter::key($entryKey)
                .': '
                .implode($this->delimiter, $this->rowCells($entryValue, $fields));
        }
    }

    // ---------------------------------------------------------------------
    // Shape detection (SPEC §9.3, §9.5)
    // ---------------------------------------------------------------------

    /**
     * Field list for an array of uniform objects, or null if it is not tabular.
     *
     * Doubles as the "nested-uniform column" test of SPEC §9.3, which is
     * exactly the same predicate applied one level down — hence the recursion.
     *
     * @param array<array-key, mixed> $array
     * @return list<Field>|null
     */
    private function tabularFields(array $array): ?array
    {
        $array = array_values($array);
        $first = $array[0] ?? null;

        if (! $first instanceof stdClass) {
            return null;
        }

        $firstEntries = Obj::entries($first);

        // Boş obje içeren dizi asla tabular olamaz, liste biçimine düşer.
        if ($firstEntries === []) {
            return null;
        }

        $keys = array_map(static fn (array $entry): string => $entry[0], $firstEntries);
        $keyLookup = array_fill_keys($keys, true);

        foreach ($array as $element) {
            if (! $element instanceof stdClass) {
                return null;
            }

            $entries = Obj::entries($element);

            // Aynı sayıda anahtar + hepsi ilk objenin kümesinde => kümeler eşit.
            // Sıra farkı serbest, spec sadece kümeyi şart koşuyor.
            if (count($entries) !== count($keys)) {
                return null;
            }

            foreach ($entries as [$entryKey]) {
                if (! isset($keyLookup[$entryKey])) {
                    return null;
                }
            }
        }

        $fields = [];

        foreach ($keys as $key) {
            $column = array_map(static fn (mixed $element): mixed => Obj::get($element, $key), $array);

            if ($this->allPrimitive($column)) {
                $fields[] = new Field($key);

                continue;
            }

            $nested = $this->tabularFields($column);

            // Sütun ne düz primitif ne de tek tip iç obje: tüm dizi tabular olamaz.
            if ($nested === null) {
                return null;
            }

            $fields[] = new Field($key, $nested);
        }

        return $fields;
    }

    /**
     * Field list for an object whose values are uniform objects (SPEC §9.5).
     *
     * @param list<array{0: string, 1: mixed}> $entries
     * @return list<Field>|null
     */
    private function keyedTabularFields(array $entries): ?array
    {
        // Tek girişli objede tablo kurmak yerden kazandırmıyor, spec de en az
        // iki giriş şartı koyuyor.
        if (count($entries) < 2) {
            return null;
        }

        return $this->tabularFields(array_map(static fn (array $entry): mixed => $entry[1], $entries));
    }

    // ---------------------------------------------------------------------
    // Cell and field rendering
    // ---------------------------------------------------------------------

    /**
     * @param list<Field> $fields
     */
    private function renderFields(array $fields): string
    {
        return implode($this->delimiter, array_map(
            fn (Field $field): string => Quoter::key($field->name)
                .($field->isLeaf() ? '' : '{'.$this->renderFields($field->children ?? []).'}'),
            $fields,
        ));
    }

    /**
     * Depth-first, pre-order walk producing one cell per leaf field (SPEC §9.3).
     *
     * @param list<Field> $fields
     * @return list<string>
     */
    private function rowCells(stdClass $object, array $fields): array
    {
        $cells = [];

        foreach ($fields as $field) {
            $value = Obj::get($object, $field->name);

            if ($field->isLeaf()) {
                $cells[] = $this->scalar($value);

                continue;
            }

            /** @var stdClass $nested */
            $nested = $value;

            foreach ($this->rowCells($nested, $field->children ?? []) as $cell) {
                $cells[] = $cell;
            }
        }

        return $cells;
    }

    private function scalar(mixed $value): string
    {
        return match (true) {
            $value === null => 'null',
            is_bool($value) => $value ? 'true' : 'false',
            is_int($value), is_float($value) => NumberFormatter::format($value),
            // Encoder tek bir doküman ayıracı kullandığı için aktif ayıraç ile
            // doküman ayıracı hep aynı; §11.1'in iki ayrı kuralı burada çakışıyor.
            is_string($value) => Quoter::value($value, $this->delimiter),
            default => throw ToonEncodeException::unsupportedType($value),
        };
    }

    /**
     * @param array<array-key, mixed> $values
     */
    private function allPrimitive(array $values): bool
    {
        foreach ($values as $value) {
            if (is_array($value) || $value instanceof stdClass) {
                return false;
            }
        }

        return true;
    }
}
