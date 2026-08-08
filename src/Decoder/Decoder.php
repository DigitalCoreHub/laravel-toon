<?php

declare(strict_types=1);

namespace DigitalCoreHub\Toon\Decoder;

use DigitalCoreHub\Toon\Exceptions\ToonDecodeException;
use DigitalCoreHub\Toon\Support\DecoderOptions;
use DigitalCoreHub\Toon\Support\Field;
use DigitalCoreHub\Toon\Support\Obj;
use stdClass;

/**
 * A conforming TOON decoder (SPEC v4.1 §13.2).
 *
 * Strict mode (the default) enforces the complete §14 checklist: declared
 * lengths, row widths, indentation invariants, duplicate keys, blank lines
 * inside a header span, and trailing content after a completed root form.
 * Non-strict mode keeps parsing wherever the spec allows leniency.
 */
final class Decoder
{
    /** @var list<Line> */
    private array $lines = [];

    private int $index = 0;

    /**
     * Content depths of the header scopes currently being read.
     *
     * Only used to decide whether a blank line falls inside a header span,
     * which is an error in strict mode (SPEC §12).
     *
     * @var list<int>
     */
    private array $spans = [];

    private readonly HeaderParser $headers;

    private readonly Lexer $lexer;

    public function __construct(
        private readonly DecoderOptions $options = new DecoderOptions,
    ) {
        $this->headers = new HeaderParser($this->options);
        $this->lexer = new Lexer($this->options);
    }

    public function decode(string $input): mixed
    {
        $this->lines = $this->lexer->tokenize($input);
        $this->index = 0;
        $this->spans = [];

        $value = $this->parseDocument();

        return $this->options->associative ? self::toAssociative($value) : $value;
    }

    // ---------------------------------------------------------------------
    // Root form discovery (SPEC §5)
    // ---------------------------------------------------------------------

    private function parseDocument(): mixed
    {
        $first = $this->nextMeaningfulIndex($this->index);

        // Yorum ve boş satırlardan ibaret doküman boş obje demek (SPEC §5).
        if ($first === null) {
            return new stdClass;
        }

        $line = $this->lines[$first];

        if ($line->depth === 0) {
            // "[]" başlık dilbilgisine uymuyor, önce onu ayıklamak gerek;
            // yoksa aşağıdaki başlık ayrıştırıcı katı modda hata fırlatır.
            if ($line->content === '[]') {
                $this->index = $first + 1;
                $this->assertNoTrailingContent();

                return [];
            }

            $header = $this->headers->parse($line->content, $line->number);

            if ($header !== null && $header->key === null) {
                $this->index = $first + 1;
                $value = $this->parseHeaderValue($header, 1, $line->number, 0);
                $this->assertNoTrailingContent();

                return $value;
            }
        }

        if ($this->isSinglePrimitiveDocument($first)) {
            $this->index = $first + 1;

            return ValueParser::value($line->content, $line->number);
        }

        return $this->parseObject(0, 0);
    }

    private function isSinglePrimitiveDocument(int $first): bool
    {
        if ($this->nextMeaningfulIndex($first + 1) !== null) {
            return false;
        }

        $line = $this->lines[$first];

        return ! $line->isListItem()
            && Scanner::findUnquoted($line->content, ':') === null
            && $this->headers->parse($line->content, $line->number) === null;
    }

    private function assertNoTrailingContent(): void
    {
        $next = $this->nextMeaningfulIndex($this->index);

        if ($next !== null && $this->options->strict) {
            throw ToonDecodeException::at(
                $this->lines[$next]->number,
                'Unexpected content after the completed root form (SPEC §5)',
            );
        }
    }

    // ---------------------------------------------------------------------
    // Objects (SPEC §8)
    // ---------------------------------------------------------------------

    private function parseObject(int $contentDepth, int $recursion): stdClass
    {
        $object = new stdClass;
        $seen = [];
        $this->parseObjectInto($object, $seen, $contentDepth, $recursion);

        return $object;
    }

    /**
     * @param array<string, true> $seen
     */
    private function parseObjectInto(stdClass $object, array &$seen, int $contentDepth, int $recursion): void
    {
        $this->guardDepth($recursion);

        while (true) {
            $this->skipBlanks();
            $line = $this->peek();

            if ($line === null || $line->depth < $contentDepth) {
                return;
            }

            if ($line->depth > $contentDepth) {
                $this->handleOverIndented($line);

                continue;
            }

            if ($line->isListItem()) {
                throw ToonDecodeException::at($line->number, 'List item outside of an array scope (SPEC §5.2)');
            }

            $this->index++;
            [$key, $value] = $this->parseField($line->content, $line->number, $contentDepth, $recursion);
            $this->assign($object, $seen, $key, $value, $line->number);
        }
    }

    /**
     * Parse one object field whose own line has already been consumed.
     *
     * @param int $fieldDepth Depth the field stands at; any scope it opens
     *                        has its content at $fieldDepth + 1. For a field
     *                        carried on a list-item hyphen line this is one
     *                        deeper than the hyphen itself (SPEC §10).
     * @return array{0: string, 1: mixed}
     */
    private function parseField(string $content, int $lineNumber, int $fieldDepth, int $recursion): array
    {
        $header = $this->headers->parse($content, $lineNumber);

        if ($header !== null) {
            if ($header->key === null) {
                if ($this->options->strict) {
                    throw ToonDecodeException::at(
                        $lineNumber,
                        'A keyless header is only valid as the document root or a list item (SPEC §6)',
                    );
                }
            } else {
                return [
                    $header->key,
                    $this->parseHeaderValue($header, $fieldDepth + 1, $lineNumber, $recursion + 1),
                ];
            }
        }

        $colon = Scanner::findUnquoted($content, ':');

        if ($colon === null) {
            throw ToonDecodeException::at($lineNumber, "Expected a \"key: value\" line but found a bare token: {$content}");
        }

        $key = ValueParser::key(trim(substr($content, 0, $colon), ' '), $lineNumber);
        $rest = trim(substr($content, $colon + 1), ' ');

        // Çıplak "key:" her zaman obje demek; boş dizi için açık "key: []"
        // biçimi var, ikisini karıştırmak round-trip'i bozar (SPEC §8).
        if ($rest === '') {
            return [$key, $this->parseNestedObject($fieldDepth + 1, $recursion)];
        }

        if ($rest === '[]') {
            return [$key, []];
        }

        return [$key, ValueParser::value($rest, $lineNumber)];
    }

    private function parseNestedObject(int $contentDepth, int $recursion): stdClass
    {
        $this->skipBlanks();
        $next = $this->peek();

        if ($next === null || $next->depth < $contentDepth) {
            return new stdClass;
        }

        if ($next->depth > $contentDepth) {
            $this->handleOverIndented($next, 'Indentation jumps more than one level');

            return $this->parseNestedObject($contentDepth, $recursion);
        }

        return $this->parseObject($contentDepth, $recursion + 1);
    }

    // ---------------------------------------------------------------------
    // Headers (SPEC §9)
    // ---------------------------------------------------------------------

    private function parseHeaderValue(Header $header, int $contentDepth, int $lineNumber, int $recursion): mixed
    {
        $this->guardDepth($recursion);

        if ($header->keyed) {
            return $this->parseEntryRows($header, $contentDepth, $recursion);
        }

        if ($header->hasFields()) {
            return $this->parseTabularRows($header, $contentDepth, $recursion);
        }

        if ($header->rest !== '') {
            return $this->parseInlineArray($header, $lineNumber);
        }

        return $this->parseListItems($header, $contentDepth, $recursion);
    }

    /**
     * @return list<mixed>
     */
    private function parseInlineArray(Header $header, int $lineNumber): array
    {
        $values = array_map(
            fn (string $token): mixed => ValueParser::value($token, $lineNumber),
            Scanner::split($header->rest, $header->delimiter->value),
        );

        $this->assertLength(count($values), $header->length, $lineNumber, 'inline value');

        return $values;
    }

    /**
     * @return list<stdClass>
     */
    private function parseTabularRows(Header $header, int $contentDepth, int $recursion): array
    {
        $rows = [];
        $leafCount = $header->leafCount();
        $delimiter = $header->delimiter->value;
        $spanOpen = false;

        while (true) {
            $this->skipBlanks();
            $line = $this->peek();

            if ($line === null || $line->depth < $contentDepth) {
                break;
            }

            if ($line->depth > $contentDepth) {
                $this->handleOverIndented($line);

                continue;
            }

            // Satır mı yoksa yeni bir anahtar-değer satırı mı olduğunu ilk
            // tırnaksız ayıraç ile ilk tırnaksız iki noktanın sırası belirler
            // (SPEC §9.3). Bu kural tablo kapsamında §5.2'nin önüne geçiyor.
            if (! $this->looksLikeRow($line->content, $delimiter)) {
                break;
            }

            // Kapsam ilk satırla açılır ve son içerik satırına kadar sürer.
            // İlk satırı işlemeden önce açmazsak, elemanın kendi içindeki boş
            // satırlar denetimden kaçıyor (SPEC §12).
            $spanOpen = $this->openSpan($spanOpen, $contentDepth);

            $this->index++;
            $cells = Scanner::split($line->content, $delimiter);
            $this->assertWidth(count($cells), $leafCount, $line->number, 'Row');

            $cursor = 0;
            $rows[] = $this->materialize($header->fields ?? [], $cells, $cursor, $line->number);
        }

        if ($spanOpen) {
            array_pop($this->spans);
        }

        $this->assertLength(count($rows), $header->length, $this->currentLineNumber(), 'row');

        return $rows;
    }

    private function looksLikeRow(string $content, string $delimiter): bool
    {
        $colon = Scanner::findUnquoted($content, ':');

        if ($colon === null) {
            return true;
        }

        $position = Scanner::findUnquoted($content, $delimiter);

        return $position !== null && $position < $colon;
    }

    private function parseEntryRows(Header $header, int $contentDepth, int $recursion): stdClass
    {
        $object = new stdClass;
        $seen = [];
        $count = 0;
        $leafCount = $header->leafCount();
        $delimiter = $header->delimiter->value;
        $spanOpen = false;

        while (true) {
            $this->skipBlanks();
            $line = $this->peek();

            if ($line === null || $line->depth < $contentDepth) {
                break;
            }

            if ($line->depth > $contentDepth) {
                $this->handleOverIndented($line);

                continue;
            }

            $colon = Scanner::findUnquoted($line->content, ':');

            // Anahtarlı kapsam yalnızca girinti azalınca biter; iki noktasız
            // satır burada hata, §9.3'ün satır/anahtar ayrımı geçerli değil.
            if ($colon === null) {
                if ($this->options->strict) {
                    throw ToonDecodeException::at($line->number, 'Line at entry-row depth has no colon (SPEC §9.5)');
                }

                $this->index++;

                continue;
            }

            $spanOpen = $this->openSpan($spanOpen, $contentDepth);
            $this->index++;

            $entryKey = ValueParser::key(trim(substr($line->content, 0, $colon), ' '), $line->number);
            $body = trim(substr($line->content, $colon + 1), ' ');
            $cells = $body === '' ? [] : Scanner::split($body, $delimiter);

            $this->assertWidth(count($cells), $leafCount, $line->number, 'Entry row');

            $cursor = 0;
            $value = $this->materialize($header->fields ?? [], $cells, $cursor, $line->number);
            $this->assign($object, $seen, $entryKey, $value, $line->number);
            $count++;
        }

        if ($spanOpen) {
            array_pop($this->spans);
        }

        $this->assertLength($count, $header->length, $this->currentLineNumber(), 'entry row');

        return $object;
    }

    /**
     * @return list<mixed>
     */
    private function parseListItems(Header $header, int $contentDepth, int $recursion): array
    {
        $items = [];
        $spanOpen = false;

        while (true) {
            $this->skipBlanks();
            $line = $this->peek();

            if ($line === null || $line->depth < $contentDepth) {
                break;
            }

            if ($line->depth > $contentDepth) {
                $this->handleOverIndented($line);

                continue;
            }

            if (! $line->isListItem()) {
                break;
            }

            $spanOpen = $this->openSpan($spanOpen, $contentDepth);
            $this->index++;
            $items[] = $this->parseListItem($line, $contentDepth, $recursion);
        }

        if ($spanOpen) {
            array_pop($this->spans);
        }

        $this->assertLength(count($items), $header->length, $this->currentLineNumber(), 'list item');

        return $items;
    }

    /**
     * Parse a single list item (SPEC §9.2, §9.4, §10).
     */
    private function parseListItem(Line $line, int $itemDepth, int $recursion): mixed
    {
        $body = $line->listItemBody();

        if ($body === '') {
            return new stdClass;
        }

        if ($body === '[]') {
            return [];
        }

        $header = $this->headers->parse($body, $line->number);

        if ($header !== null && $header->key === null) {
            if ($header->hasFields()) {
                throw ToonDecodeException::at(
                    $line->number,
                    'A keyless fields-bearing header is only valid at the document root (SPEC §6)',
                );
            }

            // Anahtarsız başlık liste elemanının kendisidir: tire satırı ile
            // aynı derinlikte durur, elemanları bir alt seviyeye iner (SPEC §10).
            return $this->parseHeaderValue($header, $itemDepth + 1, $line->number, $recursion + 1);
        }

        if ($header === null && Scanner::findUnquoted($body, ':') === null) {
            return ValueParser::value($body, $line->number);
        }

        // Tire satırındaki alan mantıken itemDepth+1'de durur; kalan alanlar da
        // aynı derinlikte kardeşi olur (SPEC §10 derinlik modeli).
        $object = new stdClass;
        $seen = [];

        [$key, $value] = $this->parseField($body, $line->number, $itemDepth + 1, $recursion + 1);
        $this->assign($object, $seen, $key, $value, $line->number);
        $this->parseObjectInto($object, $seen, $itemDepth + 1, $recursion + 1);

        return $object;
    }

    // ---------------------------------------------------------------------
    // Rows
    // ---------------------------------------------------------------------

    /**
     * Walk the field list depth-first, consuming one cell per leaf (SPEC §9.3).
     *
     * @param list<Field> $fields
     * @param list<string> $cells
     */
    private function materialize(array $fields, array $cells, int &$cursor, int $lineNumber): stdClass
    {
        $object = new stdClass;

        foreach ($fields as $field) {
            if (! $field->isLeaf()) {
                $object->{$field->name} = $this->materialize($field->children ?? [], $cells, $cursor, $lineNumber);

                continue;
            }

            // Gevşek modda hücre bitmişse alan hiç oluşmuyor; katı modda zaten
            // genişlik kontrolü bu noktaya gelmeden hata veriyor (SPEC §14.1).
            if (array_key_exists($cursor, $cells)) {
                $object->{$field->name} = ValueParser::value($cells[$cursor], $lineNumber);
            }

            $cursor++;
        }

        return $object;
    }

    // ---------------------------------------------------------------------
    // Cursor helpers
    // ---------------------------------------------------------------------

    private function peek(): ?Line
    {
        return $this->lines[$this->index] ?? null;
    }

    private function nextMeaningfulIndex(int $from): ?int
    {
        for ($i = $from; $i < count($this->lines); $i++) {
            if (! $this->lines[$i]->blank) {
                return $i;
            }
        }

        return null;
    }

    private function currentLineNumber(): ?int
    {
        return ($this->lines[$this->index] ?? $this->lines[$this->index - 1] ?? null)?->number;
    }

    private function skipBlanks(): void
    {
        while (($line = $this->peek()) !== null && $line->blank) {
            if ($this->options->strict && $this->spans !== []) {
                $next = $this->nextMeaningfulIndex($this->index + 1);

                // En dıştaki açık kapsama bakıyoruz, en içtekine değil: iç bir
                // tablonun son satırından sonra gelen boş satır o tablo için
                // "sonrası" olsa da dış dizinin span'i içinde kalabiliyor.
                if ($next !== null && $this->lines[$next]->depth >= $this->spans[0]) {
                    throw ToonDecodeException::at($line->number, 'Blank line inside an array or keyed scope (SPEC §12)');
                }
            }

            $this->index++;
        }
    }

    private function handleOverIndented(Line $line, string $message = 'Line is indented deeper than its enclosing scope'): void
    {
        if ($this->options->strict) {
            throw ToonDecodeException::at($line->number, $message.' (SPEC §14.2)');
        }

        // Skaler satır kök primitif dışında her yerde hata — gevşek modda bile.
        // Sessizce atlarsak veri kaybı olur, spec bunu açıkça yasaklıyor.
        if ($this->isScalarLine($line)) {
            throw ToonDecodeException::at(
                $line->number,
                "Bare token \"{$line->content}\" is only valid as a root primitive (SPEC §5.2, §14.2)",
            );
        }

        $this->index++;
    }

    private function isScalarLine(Line $line): bool
    {
        return ! $line->isListItem()
            && Scanner::findUnquoted($line->content, ':') === null
            && $this->headers->parse($line->content, $line->number) === null;
    }

    /**
     * Mark a header's scope as open for blank-line purposes.
     */
    private function openSpan(bool $alreadyOpen, int $contentDepth): bool
    {
        if (! $alreadyOpen) {
            $this->spans[] = $contentDepth;
        }

        return true;
    }

    private function guardDepth(int $recursion): void
    {
        if ($recursion > $this->options->maxDepth) {
            throw ToonDecodeException::maxDepthExceeded($this->options->maxDepth, $this->currentLineNumber());
        }
    }

    /**
     * @param array<string, true> $seen
     */
    private function assign(stdClass $object, array &$seen, string $key, mixed $value, int $lineNumber): void
    {
        if (isset($seen[$key]) && $this->options->strict) {
            throw ToonDecodeException::at($lineNumber, "Duplicate sibling key \"{$key}\" (SPEC §14.3)");
        }

        // Gevşek modda son yazan kazanır; spec bunu sessizce yapmamızı istiyor.
        $seen[$key] = true;
        $object->{$key} = $value;
    }

    private function assertLength(int $actual, int $declared, ?int $lineNumber, string $unit): void
    {
        if ($this->options->strict && $actual !== $declared) {
            throw ToonDecodeException::at($lineNumber, sprintf(
                'Header declares %d %s(s) but the scope contains %d (SPEC §14.1)',
                $declared,
                $unit,
                $actual,
            ));
        }
    }

    private function assertWidth(int $actual, int $expected, int $lineNumber, string $what): void
    {
        if ($this->options->strict && $actual !== $expected) {
            throw ToonDecodeException::at($lineNumber, sprintf(
                '%s has %d cell(s) but the header declares %d leaf field(s) (SPEC §14.1)',
                $what,
                $actual,
                $expected,
            ));
        }
    }

    // ---------------------------------------------------------------------
    // Output shaping
    // ---------------------------------------------------------------------

    /**
     * Convert the stdClass/list tree into Laravel-friendly associative arrays.
     *
     * Note the unavoidable consequence: an empty object and an empty array both
     * become `[]`, and PHP coerces integer-like keys to integers. Pass
     * `associative: false` when a document must survive a round trip exactly.
     */
    private static function toAssociative(mixed $value): mixed
    {
        if ($value instanceof stdClass) {
            $result = [];

            foreach (Obj::entries($value) as [$key, $item]) {
                $result[$key] = self::toAssociative($item);
            }

            return $result;
        }

        if (is_array($value)) {
            return array_map(static fn (mixed $item): mixed => self::toAssociative($item), $value);
        }

        return $value;
    }
}
