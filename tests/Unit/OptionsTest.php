<?php

declare(strict_types=1);

use DigitalCoreHub\Toon\Exceptions\ToonDecodeException;
use DigitalCoreHub\Toon\Exceptions\ToonEncodeException;
use DigitalCoreHub\Toon\Support\DecoderOptions;
use DigitalCoreHub\Toon\Support\Delimiter;
use DigitalCoreHub\Toon\Support\EncoderOptions;

describe('EncoderOptions', function (): void {

    it('defaults to the spec defaults', function (): void {
        $options = new EncoderOptions;

        expect($options->indentSize)->toBe(2)
            ->and($options->delimiter)->toBe(Delimiter::Comma);
    });

    it('accepts both snake_case and camelCase keys', function (): void {
        expect(EncoderOptions::make(['indent_size' => 4])->indentSize)->toBe(4)
            ->and(EncoderOptions::make(['indentSize' => 6])->indentSize)->toBe(6);
    });

    it('parses delimiter names and literals', function (mixed $input, Delimiter $expected): void {
        expect(EncoderOptions::make(['delimiter' => $input])->delimiter)->toBe($expected);
    })->with([
        ['comma', Delimiter::Comma],
        [',', Delimiter::Comma],
        ['tab', Delimiter::Tab],
        ["\t", Delimiter::Tab],
        ['pipe', Delimiter::Pipe],
        ['|', Delimiter::Pipe],
        [Delimiter::Pipe, Delimiter::Pipe],
    ]);

    it('rejects an unsupported delimiter', function (): void {
        expect(fn () => Delimiter::parse(';'))->toThrow(ToonEncodeException::class);
    });

    it('rejects an out-of-range indent size', function (int $size): void {
        expect(fn () => new EncoderOptions(indentSize: $size))->toThrow(ToonEncodeException::class);
    })->with([0, -1, 9]);

    it('renders indentation for a depth', function (): void {
        expect((new EncoderOptions(indentSize: 3))->indent(2))->toBe('      ');
    });

});

describe('DecoderOptions', function (): void {

    it('defaults to strict, associative decoding', function (): void {
        $options = new DecoderOptions;

        expect($options->strict)->toBeTrue()
            ->and($options->associative)->toBeTrue()
            ->and($options->indentSize)->toBe(2)
            ->and($options->maxDepth)->toBe(512);
    });

    it('accepts both option spellings', function (): void {
        $options = DecoderOptions::make([
            'indentSize' => 4,
            'strict' => false,
            'assoc' => false,
            'maxDepth' => 10,
        ]);

        expect($options->indentSize)->toBe(4)
            ->and($options->strict)->toBeFalse()
            ->and($options->associative)->toBeFalse()
            ->and($options->maxDepth)->toBe(10);
    });

    it('rejects an out-of-range indent size', function (): void {
        expect(fn () => new DecoderOptions(indentSize: 0))->toThrow(ToonDecodeException::class);
    });

});

describe('Delimiter', function (): void {

    it('declares only non-comma delimiters in a header', function (): void {
        expect(Delimiter::Comma->headerSymbol())->toBe('')
            ->and(Delimiter::Tab->headerSymbol())->toBe("\t")
            ->and(Delimiter::Pipe->headerSymbol())->toBe('|');
    });

    it('reads a delimiter back from a bracket segment symbol', function (): void {
        expect(Delimiter::fromSymbol(''))->toBe(Delimiter::Comma)
            ->and(Delimiter::fromSymbol("\t"))->toBe(Delimiter::Tab)
            ->and(Delimiter::fromSymbol('|'))->toBe(Delimiter::Pipe);
    });

    it('rejects an unknown symbol', function (): void {
        expect(fn () => Delimiter::fromSymbol(';'))->toThrow(ToonEncodeException::class);
    });

});

describe('exceptions', function (): void {

    it('carries the source line on decode failures', function (): void {
        $e = ToonDecodeException::at(7, 'boom');

        expect($e->sourceLine)->toBe(7)->and($e->getMessage())->toBe('boom (line 7)');
    });

    it('omits the line suffix when there is none', function (): void {
        expect(ToonDecodeException::at(null, 'boom')->getMessage())->toBe('boom');
    });

    it('builds descriptive encode failures', function (): void {
        expect(ToonEncodeException::unsupportedType(1.5)->getMessage())->toContain('float')
            ->and(ToonEncodeException::malformedUtf8('key')->getMessage())->toContain('UTF-8')
            ->and(ToonEncodeException::invalidJson('Syntax error')->getMessage())->toContain('Syntax error')
            ->and(ToonEncodeException::maxDepthExceeded(8)->getMessage())->toContain('8')
            ->and(ToonEncodeException::unsupportedDelimiter(';')->getMessage())->toContain('SPEC');
    });

    it('builds descriptive decode failures', function (): void {
        expect(ToonDecodeException::malformedUtf8()->getMessage())->toContain('UTF-8')
            ->and(ToonDecodeException::maxDepthExceeded(4, 2)->getMessage())->toContain('line 2')
            ->and(ToonDecodeException::invalidIndentSize(0)->getMessage())->toContain('between 1 and 8');
    });

});
