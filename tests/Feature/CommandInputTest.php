<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Storage;

/**
 * The commands share one input/output layer: local paths, "disk:path"
 * references, STDIN and raw content. It is the part most likely to silently
 * do the wrong thing, so it gets its own tests.
 */
beforeEach(function (): void {
    Storage::fake('local');

    $this->workspace = sys_get_temp_dir().'/toon-input-'.uniqid();
    mkdir($this->workspace, 0o755, true);
});

afterEach(function (): void {
    array_map(unlink(...), glob($this->workspace.'/*') ?: []);
    @rmdir($this->workspace);
});

it('reads a JSON payload passed inline', function (): void {
    $this->artisan('toon:encode', ['input' => '{"id":1}', '--no-highlight' => true])
        ->expectsOutputToContain('id: 1')
        ->assertSuccessful();
});

it('reads from a filesystem disk with a disk:path reference', function (): void {
    Storage::disk('local')->put('in/data.json', '{"id":7}');

    $this->artisan('toon:encode', ['input' => 'local:in/data.json', '--no-highlight' => true])
        ->expectsOutputToContain('id: 7')
        ->assertSuccessful();
});

it('writes to a filesystem disk with a disk:path reference', function (): void {
    $this->artisan('toon:encode', ['input' => '{"id":7}', '--output' => 'local:out/data.toon'])
        ->assertSuccessful();

    expect(Storage::disk('local')->get('out/data.toon'))->toContain('id: 7');
});

it('fails clearly when a disk file is missing', function (): void {
    $this->artisan('toon:encode', ['input' => 'local:nope/missing.json'])->assertFailed();
});

it('fails clearly when a local path does not exist', function (): void {
    $this->artisan('toon:encode', ['input' => $this->workspace.'/nope.json'])->assertFailed();
});

it('creates intermediate directories when writing out', function (): void {
    $target = $this->workspace.'/deep/nested/out.toon';

    $this->artisan('toon:encode', ['input' => '{"id":1}', '--output' => $target])->assertSuccessful();

    expect(file_exists($target))->toBeTrue();

    unlink($target);
    rmdir(dirname($target));
    rmdir(dirname($target, 2));
});

it('accepts multi-line raw TOON as decode input', function (): void {
    $this->artisan('toon:decode', ['input' => "a: 1\nb: 2", '--compact' => true])
        ->expectsOutputToContain('{"a":1,"b":2}')
        ->assertSuccessful();
});

it('honours the indent option when decoding a differently indented document', function (): void {
    $this->artisan('toon:decode', ['input' => "a:\n    b: 1", '--indent' => 4, '--compact' => true])
        ->expectsOutputToContain('{"a":{"b":1}}')
        ->assertSuccessful();
});

it('validates several documents at once and reports each', function (): void {
    file_put_contents($this->workspace.'/ok.toon', 'a: 1');
    file_put_contents($this->workspace.'/bad.toon', 'tags[3]: a,b');

    // "VALID" ararsak "INVALID" içinde eşleşiyor; sadece hatalıyı doğrulayıp
    // toplam sonuca bakmak daha kesin.
    $this->artisan('toon:validate', ['input' => [$this->workspace.'/*.toon']])
        ->expectsOutputToContain('INVALID')
        ->expectsOutputToContain('1 of 2 document(s) failed validation.')
        ->assertFailed();
});

it('validates leniently with --lax', function (): void {
    file_put_contents($this->workspace.'/bad.toon', 'tags[3]: a,b');

    $this->artisan('toon:validate', ['input' => [$this->workspace.'/bad.toon'], '--lax' => true])
        ->assertSuccessful();
});

it('reports an unreadable validate target as an error rather than crashing', function (): void {
    $this->artisan('toon:validate', ['input' => [$this->workspace.'/missing.toon']])->assertFailed();
});

it('stores to an explicit disk', function (): void {
    Storage::fake('reports');

    $this->artisan('toon:store', [
        'input' => '{"id":1}',
        'path' => 'june',
        '--disk' => 'reports',
        '--delimiter' => 'pipe',
    ])->assertSuccessful();

    expect(Storage::disk('reports')->exists('toon/june.toon'))->toBeTrue();
});

it('fails the store command on malformed JSON', function (): void {
    $this->artisan('toon:store', ['input' => '{oops', 'path' => 'x'])->assertFailed();
});

it('benchmarks every delimiter and reports throughput', function (): void {
    $this->artisan('toon:bench', ['input' => '[{"id":1,"name":"Ada"},{"id":2,"name":"Bob"}]', '--runs' => 1])
        ->expectsOutputToContain('TOON (comma)')
        ->expectsOutputToContain('encode')
        ->assertSuccessful();
});

it('fails the bench command on malformed JSON', function (): void {
    $this->artisan('toon:bench', ['input' => '{oops'])->assertFailed();
});
