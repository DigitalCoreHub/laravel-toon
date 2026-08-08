<?php

declare(strict_types=1);

namespace DigitalCoreHub\Toon\Blade;

/**
 * Compiles the `@toon($value)` Blade directive.
 */
final class ToonDirective
{
    /**
     * Render a value as a TOON block.
     *
     * The output is escaped with e() before it reaches the page: TOON is data,
     * and data rendered into HTML is an injection vector like any other.
     */
    public static function compile(string $expression): string
    {
        return '<?php echo \'<pre class="toon">\'.e(app(\'toon\')->encode('.$expression.')).\'</pre>\'; ?>';
    }

    /**
     * Render a value as TOON without the surrounding markup.
     */
    public static function compileRaw(string $expression): string
    {
        return '<?php echo e(app(\'toon\')->encode('.$expression.')); ?>';
    }
}
