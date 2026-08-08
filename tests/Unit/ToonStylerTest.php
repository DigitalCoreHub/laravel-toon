<?php

declare(strict_types=1);

use DigitalCoreHub\Toon\Console\ToonStyler;

function plain(string $toon): string
{
    // Symfony etiketlerini söküp geriye kalan metnin girdiyle birebir aynı
    // olduğunu doğruluyoruz: renklendirme asla içeriği değiştirmemeli.
    return preg_replace('/<\/?[a-z][^>]*>|<\/>/', '', ToonStyler::highlight($toon)) ?? '';
}

it('never alters the underlying text', function (string $toon): void {
    expect(str_replace('\\<', '<', plain($toon)))->toBe($toon);
})->with([
    'object' => ["id: 1\nname: Ada"],
    'tabular' => ["users[2]{id,name}:\n  1,Ada\n  2,Bob"],
    'keyed tabular' => ["stats[2:]{a,b}:\n  mon: 1,2\n  tue: 3,4"],
    'inline array' => ['tags[3]: a,b,c'],
    'list form' => ["items[2]:\n  - 1\n  - name: x"],
    'quoted values' => ['note: "has, comma"'],
    'empty forms' => ["a: []\nb:"],
    'root primitive' => ['hello'],
    'blank lines' => ["a: 1\n\nb: 2"],
]);

it('colours headers, keys and literals distinctly', function (): void {
    $output = ToonStyler::highlight("users[2]{id,active}:\n  1,true");

    expect($output)
        ->toContain('users')
        ->toContain('[2]')
        ->toContain('{id,active}')
        ->toContain('fg=magenta')   // the boolean
        ->toContain('fg=yellow');   // the number
});

it('marks null and strings with their own styles', function (): void {
    expect(ToonStyler::highlight('a: null'))->toContain('fg=red')
        ->and(ToonStyler::highlight('a: "text"'))->toContain('fg=green');
});

it('leaves blank lines untouched', function (): void {
    expect(ToonStyler::highlight("\n   \n"))->toBe("\n   \n");
});

it('escapes angle brackets so console tags in data are not interpreted', function (): void {
    // Veride "<info>" geçerse Symfony bunu etiket sanıp çıktıyı bozardı.
    expect(ToonStyler::highlight('a: "<info>"'))->toContain('\\<');
});

it('handles list-item markers', function (): void {
    expect(ToonStyler::highlight("items[1]:\n  - id: 1"))->toContain('fg=gray');
});
