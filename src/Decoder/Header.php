<?php

declare(strict_types=1);

namespace DigitalCoreHub\Toon\Decoder;

use DigitalCoreHub\Toon\Support\Delimiter;
use DigitalCoreHub\Toon\Support\Field;

/**
 * A parsed array or keyed-tabular header (SPEC §6).
 */
final class Header
{
    /**
     * @param string|null $key Null for a keyless header, valid only at the
     *                         document root or on a list-item hyphen line.
     * @param list<Field>|null $fields Null when the header carries no field list.
     * @param string $rest Trimmed content after the colon; inline array
     *                     values for a fieldless header, always empty
     *                     otherwise.
     */
    public function __construct(
        public readonly ?string $key,
        public readonly int $length,
        public readonly Delimiter $delimiter,
        public readonly bool $keyed,
        public readonly ?array $fields,
        public readonly string $rest,
    ) {}

    public function hasFields(): bool
    {
        return $this->fields !== null;
    }

    public function leafCount(): int
    {
        return Field::leafCount($this->fields ?? []);
    }
}
