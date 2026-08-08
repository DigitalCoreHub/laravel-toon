<?php

declare(strict_types=1);

namespace DigitalCoreHub\Toon\Commands\Concerns;

use DigitalCoreHub\Toon\ToonManager;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

/**
 * Shared input/output plumbing for the toon:* commands.
 */
trait ReadsToonInput
{
    /**
     * Read the command's input argument.
     *
     * Accepts a local path, a `disk:path` reference, "-" for STDIN, or the
     * literal content itself when it is clearly not a path.
     */
    protected function readInput(string $source): string
    {
        if ($source === '-') {
            $stdin = stream_get_contents(STDIN);

            if ($stdin === false || $stdin === '') {
                throw new RuntimeException('No data received on STDIN.');
            }

            return $stdin;
        }

        // "s3:reports/june.toon" gibi disk referansları. Windows sürücü
        // harfleriyle (C:\...) karışmasın diye en az iki karakter arıyoruz.
        if (preg_match('/^([a-z0-9_-]{2,}):(.+)$/i', $source, $m) === 1 && ! is_file($source)) {
            $contents = Storage::disk($m[1])->get($m[2]);

            if ($contents === null) {
                throw new RuntimeException("File not found on disk [{$m[1]}]: {$m[2]}");
            }

            return $contents;
        }

        if (is_file($source)) {
            return (string) file_get_contents($source);
        }

        // Dosya değilse içeriğin kendisi olarak kabul et (echo ile boru hattı).
        if (str_contains($source, "\n") || str_starts_with(ltrim($source), '{') || str_starts_with(ltrim($source), '[')) {
            return $source;
        }

        throw new RuntimeException("Input not found: {$source}");
    }

    protected function writeOutput(string $contents, ?string $target): void
    {
        if ($target === null) {
            $this->line($contents);

            return;
        }

        if (preg_match('/^([a-z0-9_-]{2,}):(.+)$/i', $target, $m) === 1) {
            Storage::disk($m[1])->put($m[2], $contents);
            $this->components->info("Written to disk [{$m[1]}]: {$m[2]}");

            return;
        }

        $directory = dirname($target);

        if (! is_dir($directory)) {
            mkdir($directory, 0o755, true);
        }

        file_put_contents($target, $contents."\n");
        $this->components->info("Written to {$target}");
    }

    /**
     * @return array<string, mixed>
     */
    protected function encoderOptions(): array
    {
        $options = [];

        if (($delimiter = $this->stringOption('delimiter')) !== null) {
            $options['delimiter'] = $delimiter;
        }

        if (($indent = $this->intOption('indent')) !== null) {
            $options['indent_size'] = $indent;
        }

        return $options;
    }

    /**
     * Console options are typed as array|bool|string|null; these narrow them
     * once so every call site does not have to.
     */
    protected function stringOption(string $name): ?string
    {
        $value = $this->option($name);

        return is_string($value) && $value !== '' ? $value : null;
    }

    protected function intOption(string $name): ?int
    {
        $value = $this->option($name);

        return is_numeric($value) ? (int) $value : null;
    }

    protected function stringArgument(string $name): string
    {
        $value = $this->argument($name);

        return is_string($value) ? $value : '';
    }

    protected function toon(): ToonManager
    {
        /** @var ToonManager $manager */
        $manager = $this->laravel->make('toon');

        return $manager;
    }
}
