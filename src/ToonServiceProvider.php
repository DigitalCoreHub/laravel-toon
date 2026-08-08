<?php

declare(strict_types=1);

namespace DigitalCoreHub\Toon;

use DigitalCoreHub\Toon\Blade\ToonDirective;
use DigitalCoreHub\Toon\Commands\ToonBenchCommand;
use DigitalCoreHub\Toon\Commands\ToonDecodeCommand;
use DigitalCoreHub\Toon\Commands\ToonEncodeCommand;
use DigitalCoreHub\Toon\Commands\ToonStoreCommand;
use DigitalCoreHub\Toon\Commands\ToonValidateCommand;
use DigitalCoreHub\Toon\Debug\ToonCollector;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Response;
use Illuminate\Support\ServiceProvider;
use Throwable;

/**
 * Deliberately not deferred: the Blade directives and the response macro must
 * exist on every request, whether or not anything resolves the `toon` binding.
 * The binding itself is a singleton closure, so nothing is built until used.
 */
class ToonServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/../config/toon.php', 'toon');

        $this->app->singleton('toon', function ($app): ToonManager {
            /** @var array<string, mixed> $config */
            $config = $app['config']->get('toon', []);

            $manager = ToonManager::fromConfig($config);
            $this->attachCollector($app, $manager, $config);

            return $manager;
        });

        $this->app->alias('toon', ToonManager::class);
        $this->app->alias('toon', Toon::class);
    }

    public function boot(): void
    {
        $this->registerBladeDirectives();
        $this->registerResponseMacro();

        if ($this->app->runningInConsole()) {
            $this->publishes([
                __DIR__.'/../config/toon.php' => $this->app->configPath('toon.php'),
            ], 'toon-config');

            $this->commands([
                ToonEncodeCommand::class,
                ToonDecodeCommand::class,
                ToonValidateCommand::class,
                ToonBenchCommand::class,
                ToonStoreCommand::class,
            ]);
        }
    }

    private function registerBladeDirectives(): void
    {
        Blade::directive('toon', static fn (string $expression): string => ToonDirective::compile($expression));
        Blade::directive('toonraw', static fn (string $expression): string => ToonDirective::compileRaw($expression));
    }

    /**
     * `return response()->toon($users);`
     */
    private function registerResponseMacro(): void
    {
        if (Response::hasMacro('toon')) {
            return;
        }

        Response::macro('toon', function (mixed $data, int $status = 200, array $headers = [], array $options = []) {
            /** @var ToonManager $manager */
            $manager = app('toon');

            return $manager->response($data, $status, $headers, $options);
        });
    }

    /**
     * @param array<string, mixed> $config
     */
    private function attachCollector(mixed $app, ToonManager $manager, array $config): void
    {
        /** @var array<string, mixed> $debugbar */
        $debugbar = $config['debugbar'] ?? [];

        if (($debugbar['enabled'] ?? true) !== true) {
            return;
        }

        // Sürüme özel sınıf adı KONTROL ETMİYORUZ. Debugbar v4 paketi
        // Barryvdh\Debugbar'dan Fruitcake\LaravelDebugbar'a taşıdı; sabit bir
        // sınıf adına bakan kontrol o sürümde sessizce false döner ve
        // entegrasyon hiç çalışmaz. Container bağlaması her sürümde 'debugbar'.
        if (! $app->bound('debugbar')) {
            return;
        }

        try {
            $bar = $app['debugbar'];

            if (! is_object($bar)) {
                return;
            }

            // Debugbar sürümleri arasında API oynadığı için hem varlık hem
            // hata kontrolü var; koleksiyoncu kurulamazsa paket sessizce
            // profilsiz devam etmeli, uygulamayı düşürmemeli.
            if (! method_exists($bar, 'addCollector') || ! method_exists($bar, 'hasCollector')) {
                return;
            }

            if ($bar->hasCollector('toon') === true) {
                return;
            }

            $collector = new ToonCollector;
            $bar->addCollector($collector);
            $manager->setCollector($collector);
        } catch (Throwable) {
            // yut: profil aracı hiçbir zaman uygulamayı bozmamalı
        }
    }
}
