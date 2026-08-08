<?php

declare(strict_types=1);

namespace DigitalCoreHub\Toon\Decoder;

/**
 * One physical line of a TOON document after lexical preprocessing.
 *
 * Comment lines are already gone (SPEC §5.1) and the content has had its BOM,
 * CR, indentation and trailing spaces removed (SPEC §12), so `content` is
 * exactly the text the classification rules of SPEC §5.2 operate on.
 */
final class Line
{
    public function __construct(
        /** 1-based number in the original document, for error messages. */
        public readonly int $number,
        public readonly string $content,
        public readonly int $indent,
        public readonly int $depth,
        public readonly bool $blank,
    ) {}

    public function isListItem(): bool
    {
        return $this->content === '-' || str_starts_with($this->content, '- ');
    }

    /**
     * The text a list item carries after its "- " marker.
     */
    public function listItemBody(): string
    {
        return $this->content === '-' ? '' : ltrim(substr($this->content, 2), ' ');
    }
}
