<?php

declare(strict_types=1);

namespace DigitalCoreHub\Toon\Commands;

use DigitalCoreHub\Toon\Commands\Concerns\ReadsToonInput;
use DigitalCoreHub\Toon\Support\Delimiter;
use Illuminate\Console\Command;
use Throwable;

class ToonBenchCommand extends Command
{
    use ReadsToonInput;

    protected $signature = 'toon:bench
        {input : JSON file, "disk:path", "-" for STDIN, or a raw JSON string}
        {--runs=20 : Number of encode/decode iterations to time}';

    protected $description = 'Compare TOON and JSON size, estimated tokens, and throughput';

    public function handle(): int
    {
        try {
            $json = $this->readInput($this->stringArgument('input'));
            $data = json_decode($json, false, 512, JSON_THROW_ON_ERROR);
        } catch (Throwable $e) {
            $this->components->error($e->getMessage());

            return self::FAILURE;
        }

        $toon = $this->toon();
        $runs = max(1, $this->intOption('runs') ?? 20);

        $compactJson = (string) json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

        $this->newLine();
        $this->components->info('Size');

        $rows = [];

        foreach ([Delimiter::Comma, Delimiter::Tab, Delimiter::Pipe] as $delimiter) {
            $encoded = $toon->encode($data, ['delimiter' => $delimiter]);
            $rows[$delimiter->name] = $encoded;
        }

        $this->table(
            ['Format', 'Bytes', '~Tokens', 'vs JSON'],
            array_merge(
                [['JSON (compact)', number_format(strlen($compactJson)), number_format($this->tokens($compactJson)), '—']],
                array_map(
                    fn (string $name): array => [
                        'TOON ('.strtolower($name).')',
                        number_format(strlen($rows[$name])),
                        number_format($this->tokens($rows[$name])),
                        $this->delta(strlen($compactJson), strlen($rows[$name])),
                    ],
                    array_keys($rows),
                ),
            ),
        );

        $this->components->info("Throughput ({$runs} runs)");

        $encodeMs = $this->time(fn () => $toon->encode($data), $runs);
        $canonical = $toon->encode($data);
        $decodeMs = $this->time(fn () => $toon->decode($canonical), $runs);
        $jsonEncodeMs = $this->time(fn () => json_encode($data), $runs);
        $jsonDecodeMs = $this->time(fn () => json_decode($compactJson), $runs);

        $this->table(
            ['Operation', 'TOON', 'JSON'],
            [
                ['encode', $this->ms($encodeMs), $this->ms($jsonEncodeMs)],
                ['decode', $this->ms($decodeMs), $this->ms($jsonDecodeMs)],
            ],
        );

        $this->components->warn(
            'Token counts are a rough heuristic, not a real tokenizer. '.
            'Measure with your model\'s tokenizer before quoting a number.'
        );

        return self::SUCCESS;
    }

    /**
     * Very rough token estimate: split on whitespace and punctuation runs.
     * Good enough to compare two encodings of the same data, useless as an
     * absolute figure — hence the warning printed above.
     */
    private function tokens(string $text): int
    {
        $pieces = preg_split('/([\s,;:{}\[\]|]+)/u', $text, -1, PREG_SPLIT_NO_EMPTY);

        return $pieces === false ? 0 : count($pieces);
    }

    private function delta(int $base, int $actual): string
    {
        if ($base === 0) {
            return '—';
        }

        $percent = round(100 - ($actual / $base * 100), 1);

        return $percent >= 0 ? "<info>-{$percent}%</info>" : '<comment>+'.abs($percent).'%</comment>';
    }

    private function time(callable $operation, int $runs): float
    {
        $start = hrtime(true);

        for ($i = 0; $i < $runs; $i++) {
            $operation();
        }

        return (hrtime(true) - $start) / 1_000_000 / $runs;
    }

    private function ms(float $milliseconds): string
    {
        return number_format($milliseconds, 3).' ms';
    }
}
