<?php

declare(strict_types=1);

namespace DigitalCoreHub\Toon\Tests;

use DigitalCoreHub\Toon\Facades\Toon;
use DigitalCoreHub\Toon\ToonServiceProvider;
use Orchestra\Testbench\TestCase as Orchestra;

abstract class TestCase extends Orchestra
{
    /**
     * @return list<class-string>
     */
    protected function getPackageProviders($app): array
    {
        return [ToonServiceProvider::class];
    }

    /**
     * @return array<string, class-string>
     */
    protected function getPackageAliases($app): array
    {
        return ['Toon' => Toon::class];
    }
}
