<?php

declare(strict_types=1);

namespace DigitalCoreHub\Toon\Commands;

use DigitalCoreHub\Toon\Commands\Concerns\ReadsToonInput;
use DigitalCoreHub\Toon\Console\ToonStyler;
use Illuminate\Console\Command;
use Throwable;

class ToonEncodeCommand extends Command
{
    use ReadsToonInput;

    protected $signature = 'toon:encode
        {input : JSON file, "disk:path", "-" for STDIN, or a raw JSON string}
        {--o|output= : Write to this file or "disk:path" instead of STDOUT}
        {--d|delimiter= : comma (default), tab or pipe}
        {--i|indent= : Spaces per indentation level (default 2)}
        {--stats : Show the size saved versus the JSON input}
        {--no-highlight : Disable syntax colouring}';

    protected $description = 'Convert JSON to TOON';

    public function handle(): int
    {
        try {
            $json = $this->readInput($this->stringArgument('input'));
            $toon = $this->toon()->fromJsonString($json, $this->encoderOptions());
        } catch (Throwable $e) {
            $this->components->error($e->getMessage());

            return self::FAILURE;
        }

        $output = $this->stringOption('output');

        if ($output !== null) {
            $this->writeOutput($toon, $output);
        } else {
            $this->line(
                $this->option('no-highlight') === true || ! $this->output->isDecorated()
                    ? $toon
                    : ToonStyler::highlight($toon)
            );
        }

        if ($this->option('stats') === true) {
            $this->reportSavings(strlen($json), strlen($toon));
        }

        return self::SUCCESS;
    }

    private function reportSavings(int $jsonBytes, int $toonBytes): void
    {
        $saved = $jsonBytes > 0 ? round(100 - ($toonBytes / $jsonBytes * 100), 1) : 0.0;

        $this->newLine();
        $this->components->twoColumnDetail('JSON', number_format($jsonBytes).' bytes');
        $this->components->twoColumnDetail('TOON', number_format($toonBytes).' bytes');
        $this->components->twoColumnDetail(
            'Saved',
            $saved >= 0 ? "<info>{$saved}%</info>" : "<comment>{$saved}%</comment>",
        );
    }
}
