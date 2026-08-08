<?php

declare(strict_types=1);

use Barryvdh\Debugbar\LaravelDebugbar;
use DigitalCoreHub\Toon\Debug\ToonCollector;
use DigitalCoreHub\Toon\ToonManager;

/**
 * Debugbar is an optional dependency, so the package must work with it, work
 * without it, and never take the application down when it misbehaves.
 */
beforeEach(function (): void {
    config()->set('debugbar.enabled', true);
});

it('registers a TOON collector when Debugbar is present', function (): void {
    app()->forgetInstance('toon');

    /** @var LaravelDebugbar $debugbar */
    $debugbar = app('debugbar');

    expect(app('toon'))->toBeInstanceOf(ToonManager::class)
        ->and($debugbar->hasCollector('toon'))->toBeTrue()
        ->and($debugbar->getCollector('toon'))->toBeInstanceOf(ToonCollector::class);
});

it('records encodes with timing and the size saved versus JSON', function (): void {
    app()->forgetInstance('toon');
    app('toon')->encode([['id' => 1, 'name' => 'Ada'], ['id' => 2, 'name' => 'Bob']]);

    /** @var ToonCollector $collector */
    $collector = app('debugbar')->getCollector('toon');
    $data = $collector->collect();

    expect($data['count'])->toBe(1)
        ->and($data['operations'][0]['type'])->toBe('encode')
        ->and($data['operations'][0]['toon_bytes'])->toBeGreaterThan(0)
        ->and($data['operations'][0]['saved'])->toBeGreaterThan(0)
        ->and($data['duration'])->toContain('ms');
});

it('records decodes', function (): void {
    app()->forgetInstance('toon');
    app('toon')->decode("id: 1\nname: Ada");

    $data = app('debugbar')->getCollector('toon')->collect();

    expect($data['count'])->toBe(1)
        ->and($data['operations'][0]['type'])->toBe('decode')
        ->and($data['operations'][0]['saved'])->toBeNull();
});

it('truncates enormous payloads so the panel stays usable', function (): void {
    $collector = new ToonCollector;
    $collector->recordEncode(str_repeat('x', 5000), 1.0, 6000);

    expect($collector->collect()['operations'][0]['preview'])
        ->toEndWith('… (truncated)')
        ->and(strlen($collector->collect()['operations'][0]['preview']))->toBeLessThan(2100);
});

it('exposes a widget and a badge', function (): void {
    $widgets = (new ToonCollector)->getWidgets();

    expect((new ToonCollector)->getName())->toBe('toon')
        ->and($widgets)->toHaveKeys(['toon', 'toon:badge']);
});

it('handles a zero-byte JSON baseline without dividing by zero', function (): void {
    $collector = new ToonCollector;
    $collector->recordEncode('a: 1', 0.5, 0);

    expect($collector->collect()['operations'][0]['saved'])->toBeNull();
});

it('can be switched off in config', function (): void {
    config()->set('toon.debugbar.enabled', false);
    app()->forgetInstance('toon');

    app('toon')->encode(['a' => 1]);

    // Kapalıyken hiçbir işlem kaydedilmemeli; koleksiyoncu bağlanmıyor.
    $collector = app('debugbar')->hasCollector('toon')
        ? app('debugbar')->getCollector('toon')->collect()
        : ['count' => 0];

    expect($collector['count'])->toBe(0);
});
