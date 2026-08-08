<?php

declare(strict_types=1);

use DigitalCoreHub\Toon\Decoder\Decoder;
use DigitalCoreHub\Toon\Exceptions\ToonEncodeException;
use DigitalCoreHub\Toon\Streaming\StreamWriter;
use DigitalCoreHub\Toon\Support\Delimiter;
use DigitalCoreHub\Toon\Support\EncoderOptions;

function captureStream(callable $work, ?EncoderOptions $options = null): string
{
    $handle = fopen('php://memory', 'r+');
    $writer = new StreamWriter($handle, $options ?? new EncoderOptions);

    $work($writer);

    rewind($handle);
    $contents = (string) stream_get_contents($handle);
    fclose($handle);

    return $contents;
}

it('writes a tabular array a row at a time', function (): void {
    $output = captureStream(fn (StreamWriter $w) => $w->writeTable([
        (object) ['id' => 1, 'name' => 'Ada'],
        (object) ['id' => 2, 'name' => 'Bob'],
    ]));

    expect($output)->toBe("[2]{id,name}:\n  1,Ada\n  2,Bob\n");
});

it('produces documents the decoder accepts', function (): void {
    $output = captureStream(fn (StreamWriter $w) => $w->writeTable([
        (object) ['id' => 1, 'note' => 'has,comma'],
        (object) ['id' => 2, 'note' => 'plain'],
    ], key: 'rows'));

    expect((new Decoder)->decode($output))->toBe([
        'rows' => [
            ['id' => 1, 'note' => 'has,comma'],
            ['id' => 2, 'note' => 'plain'],
        ],
    ]);
});

it('streams from a generator when given an explicit count', function (): void {
    $rows = (function (): Generator {
        foreach (range(1, 3) as $i) {
            yield (object) ['id' => $i];
        }
    })();

    expect(captureStream(fn (StreamWriter $w) => $w->writeTable($rows, count: 3)))
        ->toBe("[3]{id}:\n  1\n  2\n  3\n");
});

it('refuses a generator without a count rather than guessing', function (): void {
    $rows = (function (): Generator {
        yield (object) ['id' => 1];
    })();

    expect(fn () => captureStream(fn (StreamWriter $w) => $w->writeTable($rows)))
        ->toThrow(ToonEncodeException::class);
});

it('fails loudly when the declared count is wrong', function (): void {
    // Yanlış sayı, katı modda çözülemeyen bir doküman üretirdi; sessiz kalmak
    // yerine yazarken patlaması daha iyi.
    $rows = (function (): Generator {
        yield (object) ['id' => 1];
    })();

    expect(fn () => captureStream(fn (StreamWriter $w) => $w->writeTable($rows, count: 5)))
        ->toThrow(ToonEncodeException::class);
});

it('honours the configured delimiter', function (): void {
    $output = captureStream(
        fn (StreamWriter $w) => $w->writeTable([(object) ['a' => 1, 'b' => 2]]),
        new EncoderOptions(delimiter: Delimiter::Pipe),
    );

    expect($output)->toBe("[1|]{a|b}:\n  1|2\n");
});

it('rejects non-object rows', function (): void {
    expect(fn () => captureStream(fn (StreamWriter $w) => $w->writeTable([1, 2])))
        ->toThrow(ToonEncodeException::class);
});
