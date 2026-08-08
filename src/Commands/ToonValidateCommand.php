<?php

declare(strict_types=1);

namespace DigitalCoreHub\Toon\Commands;

use DigitalCoreHub\Toon\Commands\Concerns\ReadsToonInput;
use DigitalCoreHub\Toon\Exceptions\ToonDecodeException;
use Illuminate\Console\Command;
use Throwable;

class ToonValidateCommand extends Command
{
    use ReadsToonInput;

    protected $signature = 'toon:validate
        {input* : One or more TOON files, globs, "disk:path" references, or "-"}
        {--lax : Disable strict validation}
        {--i|indent= : Spaces per indentation level the documents use (default 2)}';

    protected $description = 'Validate TOON documents against the specification';

    public function handle(): int
    {
        $options = ['associative' => false];

        if ($this->option('lax') === true) {
            $options['strict'] = false;
        }

        if (($indent = $this->intOption('indent')) !== null) {
            $options['indent_size'] = $indent;
        }

        /** @var array<int, string> $inputs */
        $inputs = (array) $this->argument('input');

        $targets = $this->expand($inputs);
        $failed = 0;

        foreach ($targets as $target) {
            try {
                $this->toon()->decode($this->readInput($target), $options);
                $this->components->twoColumnDetail($target, '<info>VALID</info>');
            } catch (ToonDecodeException $e) {
                $failed++;
                $this->components->twoColumnDetail($target, '<fg=red>INVALID</>');
                $this->components->bulletList([$e->getMessage()]);
            } catch (Throwable $e) {
                $failed++;
                $this->components->twoColumnDetail($target, '<fg=red>ERROR</>');
                $this->components->bulletList([$e->getMessage()]);
            }
        }

        $this->newLine();

        if ($failed > 0) {
            $this->components->error(sprintf('%d of %d document(s) failed validation.', $failed, count($targets)));

            return self::FAILURE;
        }

        $this->components->info(sprintf('%d document(s) valid.', count($targets)));

        return self::SUCCESS;
    }

    /**
     * @param array<int, string> $inputs
     * @return list<string>
     */
    private function expand(array $inputs): array
    {
        $targets = [];

        foreach ($inputs as $input) {
            // Kabuk joker'i genişletmediyse (tırnaklı argüman) burada açıyoruz.
            $matches = str_contains($input, '*') ? glob($input) : false;

            foreach ($matches === false || $matches === [] ? [$input] : $matches as $match) {
                $targets[] = $match;
            }
        }

        return $targets;
    }
}
