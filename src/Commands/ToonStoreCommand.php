<?php

declare(strict_types=1);

namespace DigitalCoreHub\Toon\Commands;

use DigitalCoreHub\Toon\Commands\Concerns\ReadsToonInput;
use Illuminate\Console\Command;
use Throwable;

class ToonStoreCommand extends Command
{
    use ReadsToonInput;

    protected $signature = 'toon:store
        {input : JSON file, "disk:path", "-" for STDIN, or a raw JSON string}
        {path : Destination path on the disk, relative to the configured directory}
        {--disk= : Filesystem disk (defaults to config("toon.storage.disk"))}
        {--d|delimiter= : comma (default), tab or pipe}
        {--i|indent= : Spaces per indentation level (default 2)}';

    protected $description = 'Encode JSON and store it as a .toon file on a filesystem disk';

    public function handle(): int
    {
        try {
            $json = $this->readInput($this->stringArgument('input'));
            $disk = $this->stringOption('disk');

            $path = $this->toon()->store(
                $this->stringArgument('path'),
                json_decode($json, false, 512, JSON_THROW_ON_ERROR),
                $disk,
                $this->encoderOptions(),
            );
        } catch (Throwable $e) {
            $this->components->error($e->getMessage());

            return self::FAILURE;
        }

        $this->components->info("Stored {$path}");

        return self::SUCCESS;
    }
}
