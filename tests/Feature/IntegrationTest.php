<?php

declare(strict_types=1);

use DigitalCoreHub\Toon\Facades\Toon;
use DigitalCoreHub\Toon\Http\Middleware\NegotiateToon;
use DigitalCoreHub\Toon\Toon as ToonCore;
use DigitalCoreHub\Toon\ToonManager;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;

describe('container wiring', function (): void {

    it('binds the manager as a shared instance under every alias', function (): void {
        expect(app('toon'))->toBeInstanceOf(ToonManager::class)
            ->and(app(ToonManager::class))->toBe(app('toon'))
            ->and(app(ToonCore::class))->toBe(app('toon'));
    });

    it('publishes its config file', function (): void {
        expect(config('toon.encoder.indent_size'))->toBe(2)
            ->and(config('toon.decoder.strict'))->toBeTrue();
    });

    it('applies configured defaults instead of reading config per call', function (): void {
        config()->set('toon.encoder.indent_size', 4);
        app()->forgetInstance('toon');

        expect(app('toon')->encode(['a' => ['b' => 1]]))->toBe("a:\n    b: 1");
    });

});

describe('facade and helpers', function (): void {

    it('encodes through the facade', function (): void {
        expect(Toon::encode(['id' => 1, 'name' => 'Ada']))->toBe("id: 1\nname: Ada");
    });

    it('decodes through the facade', function (): void {
        expect(Toon::decode("id: 1\nname: Ada"))->toBe(['id' => 1, 'name' => 'Ada']);
    });

    it('exposes a fluent builder', function (): void {
        expect(Toon::from(['tags' => ['a', 'b']])->pipes()->encode())->toBe('tags[2|]: a|b')
            ->and(Toon::fromToon('a: 1')->lax()->decode())->toBe(['a' => 1]);
    });

    it('casts a builder to a string', function (): void {
        expect((string) Toon::from(['a' => 1]))->toBe('a: 1');
    });

    it('provides global helper functions', function (): void {
        expect(toon_encode(['a' => 1]))->toBe('a: 1')
            ->and(toon_decode('a: 1'))->toBe(['a' => 1])
            ->and(toon(['a' => 1]))->toBe('a: 1')
            ->and(toon())->toBeInstanceOf(ToonManager::class);
    });

    it('validates documents without throwing', function (): void {
        expect(Toon::validate('tags[2]: a,b'))->toBeTrue()
            ->and(Toon::validate('tags[3]: a,b'))->toBeFalse()
            ->and(Toon::errorFor('tags[3]: a,b'))->toContain('SPEC §14.1')
            ->and(Toon::tryDecode('tags[3]: a,b', 'fallback'))->toBe('fallback');
    });

    it('accepts Eloquent-style collections', function (): void {
        expect(Toon::encode(collect([
            ['id' => 1, 'name' => 'Ada'],
            ['id' => 2, 'name' => 'Bob'],
        ])))->toBe("[2]{id,name}:\n  1,Ada\n  2,Bob");
    });

    it('still accepts a JSON string, as 0.x did', function (): void {
        expect(Toon::encode('{"id":1}'))->toBe('id: 1');
    });

    it('treats a non-JSON string as a root primitive', function (): void {
        expect(Toon::encode('hello'))->toBe('hello');
    });

    it('converts between TOON and JSON', function (): void {
        expect(Toon::toJson('id: 1'))->toBe('{"id":1}')
            ->and(Toon::fromJsonString('{"id":1}'))->toBe('id: 1');
    });

});

describe('http', function (): void {

    it('registers a response macro', function (): void {
        Route::get('/toon-macro', fn () => response()->toon(['id' => 1]));

        $this->get('/toon-macro')
            ->assertOk()
            ->assertHeader('Content-Type', 'text/toon; charset=utf-8')
            ->assertSee('id: 1');
    });

    it('produces a downloadable attachment', function (): void {
        $response = Toon::download('report', ['id' => 1]);

        expect($response->headers->get('Content-Disposition'))->toContain('report.toon');
        expect($response->headers->get('Content-Type'))->toContain('text/toon');
    });

    it('negotiates TOON when the client asks for it', function (): void {
        Route::middleware(NegotiateToon::class)->get('/negotiated', fn () => response()->json([
            ['id' => 1, 'name' => 'Ada'],
            ['id' => 2, 'name' => 'Bob'],
        ]));

        $this->get('/negotiated', ['Accept' => 'text/toon'])
            ->assertOk()
            ->assertSee('[2]{id,name}:', false);
    });

    it('leaves JSON responses alone without the Accept header', function (): void {
        Route::middleware(NegotiateToon::class)->get('/plain', fn () => response()->json(['id' => 1]));

        $this->get('/plain')->assertOk()->assertJson(['id' => 1]);
    });

});

describe('storage', function (): void {

    beforeEach(fn () => Storage::fake('local'));

    it('stores and retrieves a document', function (): void {
        $path = Toon::store('reports/june', ['id' => 1, 'total' => 99.5]);

        expect($path)->toBe('toon/reports/june.toon')
            ->and(Storage::disk('local')->exists($path))->toBeTrue()
            ->and(Toon::retrieve('reports/june'))->toBe(['id' => 1, 'total' => 99.5]);
    });

    it('reports existence and deletes', function (): void {
        Toon::store('temp', ['a' => 1]);

        expect(Toon::exists('temp'))->toBeTrue()
            ->and(Toon::delete('temp'))->toBeTrue()
            ->and(Toon::exists('temp'))->toBeFalse();
    });

    it('bypasses the default directory for absolute paths', function (): void {
        expect(Toon::store('/root-level', ['a' => 1]))->toBe('root-level.toon');
    });

    it('round-trips through the local filesystem', function (): void {
        $path = sys_get_temp_dir().'/toon-test-'.uniqid().'/data.toon';

        Toon::toFile($path, ['a' => 1]);

        expect(Toon::fromFile($path))->toBe(['a' => 1]);

        unlink($path);
        rmdir(dirname($path));
    });

});

describe('blade', function (): void {

    it('renders a TOON block', function (): void {
        expect(Blade::render('@toon($data)', ['data' => ['id' => 1]]))
            ->toContain('<pre class="toon">')
            ->toContain('id: 1');
    });

    it('escapes rendered content', function (): void {
        expect(Blade::render('@toonraw($data)', ['data' => ['x' => '<script>']]))
            ->not->toContain('<script>');
    });

});

describe('logging', function (): void {

    it('writes an encoded payload to the log', function (): void {
        Log::spy();

        app('toon')->log(['id' => 1], 'warning');

        Log::shouldHaveReceived('log')->once()->withArgs(
            fn (string $level, string $message): bool => $level === 'warning' && str_contains($message, 'id: 1'),
        );
    });

});
