<?php

declare(strict_types=1);

namespace DigitalCoreHub\Toon\Support;

/**
 * One entry of a header's field list (SPEC §6).
 *
 * A field is either a leaf — it consumes exactly one cell from each row — or
 * it carries a nested field group, in which case it consumes as many cells as
 * its subtree has leaves (SPEC §9.3).
 */
final class Field
{
    /**
     * @param list<Field>|null $children Null for a leaf field.
     */
    public function __construct(
        public readonly string $name,
        public readonly ?array $children = null,
    ) {}

    public function isLeaf(): bool
    {
        return $this->children === null;
    }

    /**
     * Number of cells this field consumes from a row.
     *
     * @param list<Field> $fields
     */
    public static function leafCount(array $fields): int
    {
        $count = 0;

        foreach ($fields as $field) {
            $count += $field->isLeaf() ? 1 : self::leafCount($field->children ?? []);
        }

        return $count;
    }
}
