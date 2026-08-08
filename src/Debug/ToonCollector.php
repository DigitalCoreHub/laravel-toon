<?php

declare(strict_types=1);

namespace DigitalCoreHub\Toon\Debug;

use DebugBar\DataCollector\DataCollector;
use DebugBar\DataCollector\Renderable;

/**
 * Debugbar tab listing every encode/decode with its duration and the size
 * saved versus the equivalent JSON.
 *
 * Only loaded when barryvdh/laravel-debugbar is installed; the package has no
 * hard dependency on it.
 */
class ToonCollector extends DataCollector implements Renderable
{
    /** @var list<array<string, mixed>> */
    private array $operations = [];

    private float $totalDuration = 0.0;

    public function recordEncode(string $output, float $milliseconds, ?int $jsonBytes = null): void
    {
        $toonBytes = strlen($output);

        $this->operations[] = [
            'type' => 'encode',
            'duration' => $milliseconds,
            'toon_bytes' => $toonBytes,
            'json_bytes' => $jsonBytes,
            'saved' => $jsonBytes !== null && $jsonBytes > 0
                ? round(100 - ($toonBytes / $jsonBytes * 100), 1)
                : null,
            'preview' => $this->preview($output),
        ];

        $this->totalDuration += $milliseconds;
    }

    public function recordDecode(string $input, float $milliseconds): void
    {
        $this->operations[] = [
            'type' => 'decode',
            'duration' => $milliseconds,
            'toon_bytes' => strlen($input),
            'json_bytes' => null,
            'saved' => null,
            'preview' => $this->preview($input),
        ];

        $this->totalDuration += $milliseconds;
    }

    /**
     * @return array<string, mixed>
     */
    public function collect(): array
    {
        return [
            'count' => count($this->operations),
            'duration' => round($this->totalDuration, 2).' ms',
            'operations' => $this->operations,
        ];
    }

    public function getName(): string
    {
        return 'toon';
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    public function getWidgets(): array
    {
        return [
            'toon' => [
                'icon' => 'code',
                'widget' => 'PhpDebugBar.Widgets.VariableListWidget',
                'map' => 'toon',
                'default' => '{}',
            ],
            'toon:badge' => [
                'map' => 'toon.count',
                'default' => 0,
            ],
        ];
    }

    private function preview(string $value): string
    {
        // Debugbar paneli devasa payload'larda tarayıcıyı kilitliyor,
        // o yüzden burada sert bir kırpma var.
        return strlen($value) > 2000 ? substr($value, 0, 2000).'… (truncated)' : $value;
    }
}
