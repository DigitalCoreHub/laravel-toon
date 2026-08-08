<?php

declare(strict_types=1);

namespace DigitalCoreHub\Toon\Streaming;

use DigitalCoreHub\Toon\Encoder\Encoder;
use DigitalCoreHub\Toon\Encoder\Quoter;
use DigitalCoreHub\Toon\Exceptions\ToonEncodeException;
use DigitalCoreHub\Toon\Support\EncoderOptions;
use DigitalCoreHub\Toon\Support\Normalizer;
use stdClass;

/**
 * Writes a large tabular array to a stream one row at a time.
 *
 * This is the case that actually needs streaming: a million-row uniform
 * collection, where holding the whole encoded document in memory is the
 * problem. Rows are pulled from any iterable — a generator, a lazy
 * collection, an unbuffered database cursor — and written immediately, so
 * peak memory stays proportional to one row rather than the whole table.
 *
 * Anything that is not a big uniform table is better served by
 * `Toon::encode()`, which is why this class deliberately does not try to be a
 * general streaming encoder.
 */
final class StreamWriter
{
    /** @var resource */
    private $handle;

    private readonly Encoder $encoder;

    /**
     * @param resource $handle
     */
    public function __construct(
        $handle,
        private readonly EncoderOptions $options = new EncoderOptions,
        private readonly Normalizer $normalizer = new Normalizer,
    ) {
        if (! is_resource($handle)) {
            throw new ToonEncodeException('StreamWriter requires an open stream resource.');
        }

        $this->handle = $handle;
        $this->encoder = new Encoder($this->options, $this->normalizer);
    }

    /**
     * Open a writer over a file path.
     */
    public static function toFile(string $path, EncoderOptions $options = new EncoderOptions): self
    {
        $handle = @fopen($path, 'w');

        if ($handle === false) {
            throw new ToonEncodeException("Could not open {$path} for writing.");
        }

        return new self($handle, $options);
    }

    /**
     * Write a tabular array header and its rows.
     *
     * @param iterable<mixed> $rows
     * @param int|null $count Required when $rows is not countable — the
     *                        header must declare the length before any row
     *                        is seen, and a wrong count makes the document
     *                        invalid under strict decoding.
     * @param list<string>|null $fields Column order; taken from the first
     *                                  row when omitted.
     * @param string|null $key Header key; omit for a root array.
     */
    public function writeTable(iterable $rows, ?int $count = null, ?array $fields = null, ?string $key = null): int
    {
        $count ??= is_countable($rows) ? count($rows) : throw new ToonEncodeException(
            'StreamWriter::writeTable() needs an explicit $count when $rows is not countable.'
        );

        $delimiter = $this->options->delimiter;
        $written = 0;
        $headerWritten = false;

        foreach ($rows as $row) {
            $normalized = $this->normalizer->normalize($row);

            if (! $normalized instanceof stdClass) {
                throw new ToonEncodeException('StreamWriter::writeTable() expects every row to be an object.');
            }

            $values = get_object_vars($normalized);

            if (! $headerWritten) {
                $fields ??= array_map(strval(...), array_keys($values));

                $this->write(
                    ($key === null ? '' : Quoter::key($key))
                    .'['.$count.$delimiter->headerSymbol().']'
                    .'{'.implode($delimiter->value, array_map(Quoter::key(...), $fields)).'}:'
                    ."\n"
                );

                $headerWritten = true;
            }

            $cells = [];

            foreach ($fields as $field) {
                // Tek hücrelik encode: değer primitif olmalı, iç içe obje
                // burada desteklenmiyor (bu sınıf düz tablolar için).
                $cells[] = $this->encoder->encode($values[$field] ?? null);
            }

            $this->write($this->options->indent(1).implode($delimiter->value, $cells)."\n");
            $written++;
        }

        if ($written !== $count) {
            throw new ToonEncodeException(
                "Declared row count ({$count}) does not match the number of rows written ({$written})."
            );
        }

        return $written;
    }

    public function close(): void
    {
        if (is_resource($this->handle)) {
            fclose($this->handle);
        }
    }

    private function write(string $chunk): void
    {
        if (fwrite($this->handle, $chunk) === false) {
            throw new ToonEncodeException('Failed writing to the output stream.');
        }
    }
}
