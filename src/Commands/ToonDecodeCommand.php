<?php

declare(strict_types=1);

namespace DigitalCoreHub\Toon\Commands;

use DigitalCoreHub\Toon\Commands\Concerns\ReadsToonInput;
use Illuminate\Console\Command;
use Throwable;

class ToonDecodeCommand extends Command
{
    use ReadsToonInput;

    protected $signature = 'toon:decode
        {input : TOON file, "disk:path", "-" for STDIN, or raw TOON}
        {--o|output= : Write to this file or "disk:path" instead of STDOUT}
        {--compact : Emit compact JSON instead of pretty-printed}
        {--lax : Disable strict validation}
        {--i|indent= : Spaces per indentation level the document uses (default 2)}';

    protected $description = 'Convert TOON to JSON';

    public function handle(): int
    {
        $options = ['associative' => false];

        if ($this->option('lax') === true) {
            $options['strict'] = false;
        }

        if (($indent = $this->intOption('indent')) !== null) {
            $options['indent_size'] = $indent;
        }

        try {
            $value = $this->toon()->decode($this->readInput($this->stringArgument('input')), $options);
        } catch (Throwable $e) {
            $this->components->error($e->getMessage());

            return self::FAILURE;
        }

        $flags = JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR;

        if ($this->option('compact') !== true) {
            $flags |= JSON_PRETTY_PRINT;
        }

        $this->writeOutput((string) json_encode($value, $flags), $this->stringOption('output'));

        return self::SUCCESS;
    }
}
