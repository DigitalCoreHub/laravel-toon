<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Storage;

beforeEach(function (): void {
    $this->workspace = sys_get_temp_dir().'/toon-cli-'.uniqid();
    mkdir($this->workspace, 0o755, true);

    $this->jsonFile = $this->workspace.'/input.json';
    file_put_contents($this->jsonFile, json_encode([
        ['id' => 1, 'name' => 'Ada'],
        ['id' => 2, 'name' => 'Bob'],
    ]));

    $this->toonFile = $this->workspace.'/input.toon';
    file_put_contents($this->toonFile, "[2]{id,name}:\n  1,Ada\n  2,Bob\n");
});

afterEach(function (): void {
    array_map(unlink(...), glob($this->workspace.'/*') ?: []);
    @rmdir($this->workspace);
});

describe('toon:encode', function (): void {

    it('converts a JSON file to TOON', function (): void {
        $this->artisan('toon:encode', ['input' => $this->jsonFile, '--no-highlight' => true])
            ->expectsOutputToContain('[2]{id,name}:')
            ->assertSuccessful();
    });

    it('writes to an output file', function (): void {
        $out = $this->workspace.'/out.toon';

        $this->artisan('toon:encode', ['input' => $this->jsonFile, '--output' => $out])->assertSuccessful();

        expect(trim((string) file_get_contents($out)))->toBe("[2]{id,name}:\n  1,Ada\n  2,Bob");
    });

    it('honours delimiter and indent options', function (): void {
        $out = $this->workspace.'/piped.toon';

        $this->artisan('toon:encode', [
            'input' => $this->jsonFile,
            '--output' => $out,
            '--delimiter' => 'pipe',
            '--indent' => 4,
        ])->assertSuccessful();

        expect((string) file_get_contents($out))->toContain('[2|]{id|name}:')->toContain('    1|Ada');
    });

    it('reports size savings', function (): void {
        $this->artisan('toon:encode', ['input' => $this->jsonFile, '--stats' => true, '--no-highlight' => true])
            ->expectsOutputToContain('Saved')
            ->assertSuccessful();
    });

    it('fails cleanly on invalid JSON', function (): void {
        file_put_contents($this->workspace.'/bad.json', '{oops');

        $this->artisan('toon:encode', ['input' => $this->workspace.'/bad.json'])->assertFailed();
    });

});

describe('toon:decode', function (): void {

    it('converts TOON back to JSON', function (): void {
        $out = $this->workspace.'/out.json';

        $this->artisan('toon:decode', ['input' => $this->toonFile, '--output' => $out, '--compact' => true])
            ->assertSuccessful();

        expect(trim((string) file_get_contents($out)))
            ->toBe('[{"id":1,"name":"Ada"},{"id":2,"name":"Bob"}]');
    });

    it('fails on a malformed document', function (): void {
        file_put_contents($this->workspace.'/bad.toon', 'tags[9]: a,b');

        $this->artisan('toon:decode', ['input' => $this->workspace.'/bad.toon'])->assertFailed();
    });

    it('accepts the same document in lax mode', function (): void {
        file_put_contents($this->workspace.'/bad.toon', 'tags[9]: a,b');

        $this->artisan('toon:decode', ['input' => $this->workspace.'/bad.toon', '--lax' => true])
            ->assertSuccessful();
    });

});

describe('toon:validate', function (): void {

    it('passes a valid document', function (): void {
        $this->artisan('toon:validate', ['input' => [$this->toonFile]])
            ->expectsOutputToContain('VALID')
            ->assertSuccessful();
    });

    it('fails and explains an invalid document', function (): void {
        file_put_contents($this->workspace.'/bad.toon', "items[3]{a}:\n  1\n  2");

        $this->artisan('toon:validate', ['input' => [$this->workspace.'/bad.toon']])
            ->expectsOutputToContain('INVALID')
            ->assertFailed();
    });

});

describe('toon:store', function (): void {

    it('stores an encoded document on a disk', function (): void {
        Storage::fake('local');

        $this->artisan('toon:store', ['input' => $this->jsonFile, 'path' => 'exports/people'])
            ->assertSuccessful();

        expect(Storage::disk('local')->exists('toon/exports/people.toon'))->toBeTrue();
    });

});

describe('toon:bench', function (): void {

    it('compares TOON against JSON', function (): void {
        $this->artisan('toon:bench', ['input' => $this->jsonFile, '--runs' => 2])
            ->expectsOutputToContain('JSON (compact)')
            ->assertSuccessful();
    });

});
