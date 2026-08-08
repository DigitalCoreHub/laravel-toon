<?php

declare(strict_types=1);

namespace DigitalCoreHub\Toon;

use DigitalCoreHub\Toon\Exceptions\ToonEncodeException;
use DigitalCoreHub\Toon\Support\Delimiter;
use RuntimeException;
use Stringable;

/**
 * Fluent wrapper around {@see Toon}.
 *
 * Collects a source and any per-call options, then runs a single encode or
 * decode when a terminal method is reached.
 */
class ToonBuilder implements Stringable
{
    private mixed $source = null;

    private ?string $operation = null;

    /** @var array<string, mixed> */
    private array $options = [];

    public function __construct(
        private readonly Toon $manager,
    ) {}

    // ---------------------------------------------------------------------
    // Sources
    // ---------------------------------------------------------------------

    public function from(mixed $data): static
    {
        $this->source = $data;
        $this->operation = 'encode';

        return $this;
    }

    public function fromJson(string $json): static
    {
        return $this->from($json);
    }

    /**
     * @param array<array-key, mixed> $array
     */
    public function fromArray(array $array): static
    {
        return $this->from($array);
    }

    public function fromToon(string $toon): static
    {
        $this->source = $toon;
        $this->operation = 'decode';

        return $this;
    }

    // ---------------------------------------------------------------------
    // Options
    // ---------------------------------------------------------------------

    public function indent(int $spaces): static
    {
        $this->options['indent_size'] = $spaces;

        return $this;
    }

    public function delimiter(Delimiter|string $delimiter): static
    {
        $this->options['delimiter'] = $delimiter;

        return $this;
    }

    public function tabs(): static
    {
        return $this->delimiter(Delimiter::Tab);
    }

    public function pipes(): static
    {
        return $this->delimiter(Delimiter::Pipe);
    }

    public function strict(bool $strict = true): static
    {
        $this->options['strict'] = $strict;

        return $this;
    }

    /**
     * Accept every leniency the spec permits instead of erroring.
     */
    public function lax(): static
    {
        return $this->strict(false);
    }

    /**
     * Decode JSON objects as stdClass instead of associative arrays.
     */
    public function objects(): static
    {
        $this->options['associative'] = false;

        return $this;
    }

    // ---------------------------------------------------------------------
    // Terminals
    // ---------------------------------------------------------------------

    public function encode(): string
    {
        if ($this->operation !== 'encode') {
            throw new RuntimeException('Nothing to encode. Call from(), fromArray() or fromJson() first.');
        }

        return $this->manager->encode($this->source, $this->options);
    }

    public function decode(): mixed
    {
        if ($this->operation !== 'decode') {
            throw new RuntimeException('Nothing to decode. Call fromToon() first.');
        }

        if (! is_string($this->source)) {
            throw ToonEncodeException::unsupportedType($this->source);
        }

        return $this->manager->decode($this->source, $this->options);
    }

    public function toJson(int $flags = 0): string
    {
        $value = $this->operation === 'decode'
            ? $this->manager->decode((string) $this->source, ['associative' => false] + $this->options)
            : $this->source;

        return (string) json_encode($value, $flags | JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
    }

    public function __toString(): string
    {
        return $this->encode();
    }
}
