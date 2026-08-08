<?php

declare(strict_types=1);

namespace DigitalCoreHub\Toon\Tests;

use DigitalCoreHub\Toon\Facades\Toon;
use DigitalCoreHub\Toon\ToonServiceProvider;
use Fruitcake\LaravelDebugbar\ServiceProvider;
use Orchestra\Testbench\TestCase as Orchestra;

abstract class TestCase extends Orchestra
{
    /**
     * @return list<class-string>
     */
    protected function getPackageProviders($app): array
    {
        $providers = [];

        // Debugbar sadece geliştirme bağımlılığı. Kuruluysa yükleyip
        // entegrasyonu gerçekten test ediyoruz; yoksa suite yine çalışmalı.
        if (class_exists(ServiceProvider::class)) {
            $providers[] = ServiceProvider::class;
        }

        // Bizimki sonra gelmeli: koleksiyoncu 'debugbar' bağlandıktan sonra
        // takılıyor (SPEC dışı, tamamen Laravel yaşam döngüsü meselesi).
        $providers[] = ToonServiceProvider::class;

        return $providers;
    }

    protected function defineEnvironment($app): void
    {
        $app['config']->set('debugbar.enabled', true);
    }

    /**
     * @return array<string, class-string>
     */
    protected function getPackageAliases($app): array
    {
        return ['Toon' => Toon::class];
    }
}
