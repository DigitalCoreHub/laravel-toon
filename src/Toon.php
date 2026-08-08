<?php

declare(strict_types=1);

namespace DigitalCoreHub\Toon;

use DigitalCoreHub\Toon\Decoder\Decoder;
use DigitalCoreHub\Toon\Encoder\Encoder;
use DigitalCoreHub\Toon\Exceptions\ToonException;
use DigitalCoreHub\Toon\Support\DecoderOptions;
use DigitalCoreHub\Toon\Support\EncoderOptions;
use DigitalCoreHub\Toon\Support\Normalizer;
use Throwable;

/**
 * Entry point for encoding and decoding TOON documents.
 *
 * Options are resolved once, when the container builds this object, rather
 * than on every call — the 0.x encoder read config() inside its innermost
 * loops, which dominated the profile on large payloads.
 */
class Toon
{
    private readonly Normalizer $normalizer;

    public function __construct(
        private readonly EncoderOptions $encoderOptions = new EncoderOptions,
        private readonly DecoderOptions $decoderOptions = new DecoderOptions,
    ) {
        $this->normalizer = new Normalizer($this->decoderOptions->maxDepth);
    }

    /**
     * Build an instance from a `config('toon')`-shaped array.
     *
     * @param array<string, mixed> $config
     */
    public static function fromConfig(array $config): self
    {
        /** @var array<string, mixed> $encoder */
        $encoder = $config['encoder'] ?? [];
        /** @var array<string, mixed> $decoder */
        $decoder = $config['decoder'] ?? [];

        return new self(EncoderOptions::make($encoder), DecoderOptions::make($decoder));
    }

    // ---------------------------------------------------------------------
    // Core API
    // ---------------------------------------------------------------------

    /**
     * Encode any value — array, Collection, Eloquent model, enum, JSON string — to TOON.
     *
     * @param array<string, mixed> $options Per-call overrides: indent_size, delimiter.
     */
    public function encode(mixed $data, array $options = []): string
    {
        return (new Encoder($this->encoderOptions($options), $this->normalizer))
            ->encode($this->unwrapJsonString($data));
    }

    /**
     * Decode a TOON document.
     *
     * Returns associative arrays by default; pass `['associative' => false]`
     * to get stdClass objects, which is the only shape that round-trips a
     * document exactly (see the README's PHP deviations section).
     *
     * @param array<string, mixed> $options Per-call overrides: strict, associative, indent_size, max_depth.
     */
    public function decode(string $toon, array $options = []): mixed
    {
        return (new Decoder($this->decoderOptions($options)))->decode($toon);
    }

    /**
     * Decode, returning $default instead of throwing on malformed input.
     *
     * @param array<string, mixed> $options
     */
    public function tryDecode(string $toon, mixed $default = null, array $options = []): mixed
    {
        try {
            return $this->decode($toon, $options);
        } catch (ToonException) {
            return $default;
        }
    }

    /**
     * @param array<string, mixed> $options
     */
    public function validate(string $toon, array $options = []): bool
    {
        return $this->errorFor($toon, $options) === null;
    }

    /**
     * The reason a document is invalid, or null when it decodes cleanly.
     *
     * @param array<string, mixed> $options
     */
    public function errorFor(string $toon, array $options = []): ?string
    {
        try {
            $this->decode($toon, $options);

            return null;
        } catch (Throwable $e) {
            return $e->getMessage();
        }
    }

    /**
     * Re-encode a JSON string as TOON.
     *
     * @param array<string, mixed> $options
     */
    public function fromJsonString(string $json, array $options = []): string
    {
        return $this->encode($this->normalizer->fromJson($json), $options);
    }

    /**
     * Decode TOON and re-encode it as JSON.
     *
     * @param array<string, mixed> $options
     */
    public function toJson(string $toon, int $flags = 0, array $options = []): string
    {
        return (string) json_encode(
            $this->decode($toon, ['associative' => false] + $options),
            $flags | JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES,
        );
    }

    // ---------------------------------------------------------------------
    // Fluent builder
    // ---------------------------------------------------------------------

    public function from(mixed $data): ToonBuilder
    {
        return (new ToonBuilder($this))->from($data);
    }

    public function fromJson(string $json): ToonBuilder
    {
        return (new ToonBuilder($this))->fromJson($json);
    }

    /**
     * @param array<array-key, mixed> $array
     */
    public function fromArray(array $array): ToonBuilder
    {
        return (new ToonBuilder($this))->from($array);
    }

    public function fromToon(string $toon): ToonBuilder
    {
        return (new ToonBuilder($this))->fromToon($toon);
    }

    // ---------------------------------------------------------------------
    // Option resolution
    // ---------------------------------------------------------------------

    /**
     * @param array<string, mixed> $overrides
     */
    private function encoderOptions(array $overrides): EncoderOptions
    {
        if ($overrides === []) {
            return $this->encoderOptions;
        }

        return EncoderOptions::make($overrides + [
            'indent_size' => $this->encoderOptions->indentSize,
            'delimiter' => $this->encoderOptions->delimiter,
        ]);
    }

    /**
     * @param array<string, mixed> $overrides
     */
    private function decoderOptions(array $overrides): DecoderOptions
    {
        if ($overrides === []) {
            return $this->decoderOptions;
        }

        return DecoderOptions::make($overrides + [
            'indent_size' => $this->decoderOptions->indentSize,
            'strict' => $this->decoderOptions->strict,
            'associative' => $this->decoderOptions->associative,
            'max_depth' => $this->decoderOptions->maxDepth,
        ]);
    }

    /**
     * 0.x accepted a JSON string wherever an array was accepted, and plenty of
     * code relies on it. A bare string is otherwise a perfectly valid TOON
     * root primitive, so only strings that actually parse as JSON objects or
     * arrays are unwrapped — "hello" stays the string "hello".
     */
    private function unwrapJsonString(mixed $data): mixed
    {
        if (! is_string($data)) {
            return $data;
        }

        $trimmed = ltrim($data);

        if ($trimmed === '' || ($trimmed[0] !== '{' && $trimmed[0] !== '[')) {
            return $data;
        }

        $decoded = json_decode($data, false);

        return json_last_error() === JSON_ERROR_NONE ? $decoded : $data;
    }
}
