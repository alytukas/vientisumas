<?php

namespace Alyta\Vientisumas;

use Alyta\Vientisumas\Console\BuildManifestCommand;
use Alyta\Vientisumas\Console\HistoryCommand;
use Alyta\Vientisumas\Console\VerifyCommand;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\ServiceProvider;

class VientisumasServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/../config/vientisumas.php', 'vientisumas');

        // Abi klasės be būsenos, tad vienas egzempliorius visam procesui.
        $this->app->singleton(IntegrityManifest::class);
        $this->app->singleton(IntegrityHistory::class);
    }

    public function boot(): void
    {
        $this->loadViewsFrom(__DIR__.'/../resources/views', 'vientisumas');

        if (! $this->app->runningInConsole()) {
            return;
        }

        $this->commands([
            BuildManifestCommand::class,
            VerifyCommand::class,
            HistoryCommand::class,
        ]);

        $this->publishes([
            __DIR__.'/../config/vientisumas.php' => config_path('vientisumas.php'),
        ], 'vientisumas-config');

        $this->publishes([
            __DIR__.'/../resources/views' => resource_path('views/vendor/vientisumas'),
        ], 'vientisumas-views');

        $this->schedule();
    }

    /**
     * Užregistruoja patikras Laravel tvarkaraštyje.
     *
     | Per `callAfterResolving`, o ne `$this->app->booted()`: tvarkaraštis
     | sukuriamas tik tada, kai jo kam nors prireikia, ir taip paketas
     | neprikelia jo kiekvienos `artisan` komandos metu.
     |
     | `withoutOverlapping` reikalingas realiai: pilna patikra dideliame
     | projekte trunka minutes, o cron'as suka kas minutę.
     */
    private function schedule(): void
    {
        $this->callAfterResolving(Schedule::class, function (Schedule $schedule): void {
            // Tikrinama čia, o ne anksčiau: visi tvarkaraščio nustatymai
            // nuskaitomi vienu metu, kai jų iš tikrųjų prireikia.
            if (! config('vientisumas.tvarkarastis.ijungtas', true)) {
                return;
            }

            foreach ((array) config('vientisumas.tvarkarastis.greita', []) as $time) {
                $schedule->command(VerifyCommand::class, ['--laiskas'])
                    ->dailyAt((string) $time)
                    ->withoutOverlapping()
                    ->runInBackground();
            }

            $full = config('vientisumas.tvarkarastis.pilna');

            if ($full !== null) {
                $schedule->command(VerifyCommand::class, ['--pilna', '--laiskas'])
                    ->dailyAt((string) $full)
                    ->withoutOverlapping()
                    ->runInBackground();
            }
        });
    }
}
