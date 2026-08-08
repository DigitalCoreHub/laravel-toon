<?php

declare(strict_types=1);

use DigitalCoreHub\Toon\Decoder\Decoder;
use DigitalCoreHub\Toon\Encoder\Encoder;
use DigitalCoreHub\Toon\Support\DecoderOptions;
use DigitalCoreHub\Toon\Support\Delimiter;
use DigitalCoreHub\Toon\Support\EncoderOptions;

/**
 * Runs the official toon-format/spec fixture suite.
 *
 * This is the test that decides whether the package can honestly claim to
 * implement TOON. Everything else in the suite guards our own conveniences;
 * this one guards interoperability with every other implementation.
 */
describe('TOON specification conformance', function (): void {

    it('encodes per the specification', function (object $case): void {
        $options = $case->options ?? new stdClass;

        $encoder = new Encoder(new EncoderOptions(
            indentSize: (int) ($options->indentSize ?? 2),
            delimiter: Delimiter::parse($options->delimiter ?? ','),
        ));

        if ($case->shouldError ?? false) {
            expect(fn () => $encoder->encode($case->input))->toThrow(Exception::class);

            return;
        }

        expect($encoder->encode($case->input))->toBe($case->expected);
    })->with(specFixtures('encode'));

    it('decodes per the specification', function (object $case): void {
        $options = $case->options ?? new stdClass;

        $decoder = new Decoder(new DecoderOptions(
            indentSize: (int) ($options->indentSize ?? 2),
            strict: (bool) ($options->strict ?? true),
            associative: false,
        ));

        if ($case->shouldError ?? false) {
            expect(fn () => $decoder->decode($case->input))->toThrow(Exception::class);

            return;
        }

        expect(jsonModelEquals($decoder->decode($case->input), $case->expected))->toBeTrue();
    })->with(specFixtures('decode'));

});

describe('specification examples', function (): void {

    $examples = __DIR__.'/../Fixtures/spec/examples';

    it('converts the documented JSON/TOON pairs in both directions', function (string $json) use ($examples): void {
        $value = json_decode((string) file_get_contents("{$examples}/conversions/{$json}.json"), false, 512, JSON_THROW_ON_ERROR);
        $toon = rtrim((string) file_get_contents("{$examples}/conversions/{$json}.toon"), "\n");

        expect((new Encoder)->encode($value))->toBe($toon)
            ->and(jsonModelEquals((new Decoder(new DecoderOptions(associative: false)))->decode($toon), $value))->toBeTrue();
    })->with(['tabular-arrays', 'keyed-tabular-objects', 'nested-field-groups']);

    it('accepts every valid example', function (string $file): void {
        expect(fn () => (new Decoder)->decode((string) file_get_contents($file)))->not->toThrow(Exception::class);
    })->with(fn () => glob(__DIR__.'/../Fixtures/spec/examples/valid/*.toon') ?: []);

    it('rejects every invalid example', function (string $file): void {
        expect(fn () => (new Decoder)->decode((string) file_get_contents($file)))->toThrow(Exception::class);
    })->with(fn () => glob(__DIR__.'/../Fixtures/spec/examples/invalid/*.toon') ?: []);

});
