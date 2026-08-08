<?php

declare(strict_types=1);
require __DIR__.'/../vendor/autoload.php';
use DigitalCoreHub\Toon\Encoder\Encoder;
use DigitalCoreHub\Toon\Support\Delimiter;
use DigitalCoreHub\Toon\Support\EncoderOptions;

mt_srand(42);
$firstNames = ['Ada', 'Bob', 'Cem', 'Deniz', 'Elif', 'Ferit', 'Gizem', 'Hakan', 'Irmak', 'Jale', 'Kaan', 'Lale', 'Mert', 'Nur', 'Onur', 'Pelin'];
$roles = ['admin', 'editor', 'viewer', 'owner'];
$cities = ['Istanbul', 'Ankara', 'Izmir', 'Bursa', 'Antalya'];

// 1) Flat uniform table — TOON's best case
$users = [];
for ($i = 1; $i <= 100; $i++) {
    $users[] = (object) [
        'id' => $i,
        'name' => $firstNames[$i % 16].' '.chr(65 + $i % 26).'.',
        'email' => 'user'.$i.'@example.com',
        'role' => $roles[$i % 4],
        'active' => $i % 3 !== 0,
        'logins' => mt_rand(0, 900),
    ];
}

// 2) Nested uniform — nested field groups
$orders = [];
for ($i = 1; $i <= 60; $i++) {
    $orders[] = (object) [
        'id' => 1000 + $i,
        'customer' => (object) ['name' => $firstNames[$i % 16], 'city' => $cities[$i % 5]],
        'total' => round(mt_rand(1000, 90000) / 100, 2),
        'status' => ['paid', 'pending', 'refunded'][$i % 3],
    ];
}

// 3) Deep / non-uniform — TOON's worst case
$config = (object) [
    'app' => (object) ['name' => 'Acme', 'env' => 'production', 'debug' => false],
    'services' => (object) [
        'mail' => (object) ['driver' => 'smtp', 'host' => 'smtp.example.com', 'port' => 587],
        'queue' => (object) ['driver' => 'redis', 'retry_after' => 90],
    ],
    'features' => ['billing', 'sso'],
    'limits' => (object) ['rate' => 1000, 'burst' => 50],
];

// 4) Single record
$one = (object) ['id' => 7, 'name' => 'Ada Lovelace', 'email' => 'ada@example.com', 'role' => 'admin'];

$sets = ['users (100 uniform rows)' => $users, 'orders (60 rows, nested objects)' => $orders, 'config (deep, non-uniform)' => $config, 'single record' => $one];
$out = [];
foreach ($sets as $label => $data) {
    $row = ['label' => $label];
    $row['json_min'] = json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    $row['json_pretty'] = json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    foreach (['comma' => Delimiter::Comma, 'tab' => Delimiter::Tab, 'pipe' => Delimiter::Pipe] as $n => $d) {
        $row['toon_'.$n] = (new Encoder(new EncoderOptions(delimiter: $d)))->encode($data);
    }
    $out[] = $row;
}
file_put_contents(__DIR__.'/bench.json', json_encode($out, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
echo 'wrote '.count($out)." datasets\n";
