<?php

declare(strict_types=1);

use DigitalCoreHub\Toon\Exceptions\ToonDecodeException;
use DigitalCoreHub\Toon\Exceptions\ToonEncodeException;
use DigitalCoreHub\Toon\Facades\Toon;
use DigitalCoreHub\Toon\Streaming\StreamWriter;
use DigitalCoreHub\Toon\Toon as ToonCore;
use Illuminate\Support\Facades\Storage;

/**
 * The failure branches. These are the ones that never run in development and
 * so are exactly where a typo survives to production.
 */
beforeEach(function (): void {
    $this->workspace = sys_get_temp_dir().'/toon-errors-'.uniqid();
    mkdir($this->workspace, 0o755, true);
});

afterEach(function (): void {
    array_map(unlink(...), glob($this->workspace.'/*') ?: []);
    @rmdir($this->workspace);
});

describe('StreamWriter', function (): void {

    it('opens and writes a file', function (): void {
        $path = $this->workspace.'/table.toon';

        $writer = StreamWriter::toFile($path);
        $writer->writeTable([(object) ['id' => 1], (object) ['id' => 2]], key: 'rows');
        $writer->close();

        expect(Toon::fromFile($path))->toBe(['rows' => [['id' => 1], ['id' => 2]]]);
    });

    it('refuses a path it cannot open', function (): void {
        expect(fn () => StreamWriter::toFile($this->workspace.'/no/such/dir/x.toon'))
            ->toThrow(ToonEncodeException::class);
    });

    it('refuses anything that is not an open stream', function (): void {
        expect(fn () => new StreamWriter('not a resource'))->toThrow(ToonEncodeException::class);
    });

    it('reports a write failure instead of losing rows silently', function (): void {
        // Salt okunur akış: fwrite false döner. Sessizce yutulursa dosya
        // eksik yazılır ve kimse fark etmez.
        $handle = fopen('php://memory', 'r');
        $writer = new StreamWriter($handle);

        expect(fn () => $writer->writeTable([(object) ['id' => 1]]))->toThrow(ToonEncodeException::class);

        $writer->close();
    });

    it('is safe to close twice', function (): void {
        $writer = StreamWriter::toFile($this->workspace.'/twice.toon');
        $writer->close();
        $writer->close();
    })->throwsNoExceptions();

});

describe('filesystem failures', function (): void {

    it('reports a missing local file', function (): void {
        expect(fn () => Toon::fromFile($this->workspace.'/nope.toon'))->toThrow(ToonDecodeException::class);
    });

    it('reports a missing file on a disk', function (): void {
        Storage::fake('local');

        expect(fn () => Toon::retrieve('nope'))->toThrow(ToonDecodeException::class);
    });

    it('refuses to write into a path it cannot create', function (): void {
        // Var olan bir dosyanın altına dizin açılamaz.
        $blocker = $this->workspace.'/blocker';
        file_put_contents($blocker, 'x');

        expect(fn () => Toon::toFile($blocker.'/nested/out.toon', ['a' => 1]))
            ->toThrow(ToonDecodeException::class);
    });

});

describe('configuration', function (): void {

    it('builds the core from a config array', function (): void {
        $toon = ToonCore::fromConfig([
            'encoder' => ['indent_size' => 4, 'delimiter' => 'pipe'],
            'decoder' => ['strict' => false],
        ]);

        expect($toon->encode(['a' => ['b' => 1]]))->toBe("a:\n    b: 1")
            ->and($toon->encode(['t' => ['x', 'y']]))->toBe('t[2|]: x|y')
            ->and($toon->decode('tags[9]: a,b'))->toBe(['tags' => ['a', 'b']]);
    });

    it('falls back to defaults when sections are absent', function (): void {
        expect(ToonCore::fromConfig([])->encode(['a' => 1]))->toBe('a: 1');
    });

    it('drops the charset parameter when configured empty', function (): void {
        config()->set('toon.http.charset', null);
        app()->forgetInstance('toon');

        expect(app('toon')->contentType())->toBe('text/toon');
    });

});

describe('decoder leniency branches', function (): void {

    $lax = ['strict' => false];

    it('skips an over-indented line rather than failing', function () use ($lax): void {
        expect(Toon::decode("a: 1\n    stray: 2", $lax))->toBe(['a' => 1]);
    });

    it('skips a colon-less line at entry-row depth', function () use ($lax): void {
        expect(Toon::decode("s[2:]{a}:\n  x: 1\n  junk\n  y: 2", $lax))
            ->toBe(['s' => ['x' => ['a' => 1], 'y' => ['a' => 2]]]);
    });

    it('leaves a leaf field absent when a row runs out of cells', function () use ($lax): void {
        expect(Toon::decode("r[1]{a,b}:\n  1", $lax))->toBe(['r' => [['a' => 1]]]);
    });

    it('ignores surplus cells', function () use ($lax): void {
        expect(Toon::decode("r[1]{a}:\n  1,2,3", $lax))->toBe(['r' => [['a' => 1]]]);
    });

    it('falls through a malformed header to a key-value line', function () use ($lax): void {
        expect(Toon::decode('foo [2]: bar', $lax))->toBe(['foo [2]' => 'bar']);
    });

    it('tolerates a keyless header in field position', function () use ($lax): void {
        expect(Toon::decode("a: 1\n[2]: x,y", $lax))->toBe(['a' => 1, '[2]' => 'x,y']);
    });

    it('ignores blank lines inside a scope', function () use ($lax): void {
        expect(Toon::decode("items[2]:\n  - a: 1\n\n  - a: 2", $lax))
            ->toBe(['items' => [['a' => 1], ['a' => 2]]]);
    });

    it('ignores trailing content after a root array', function () use ($lax): void {
        expect(Toon::decode("[1]: a\nextra: 1", $lax))->toBe(['a']);
    });

    it('accepts indentation that is not a multiple of the indent size', function () use ($lax): void {
        expect(Toon::decode("a:\n   b: 1", $lax))->toBe(['a' => ['b' => 1]]);
    });

    it('still refuses a duplicate field name in a header', function (): void {
        expect(fn () => Toon::decode("r[1]{a,a}:\n  1,2"))->toThrow(ToonDecodeException::class);
    });

});
