<?php

namespace Alyta\Vientisumas;

use Alyta\Vientisumas\Console\BuildManifestCommand;
use Alyta\Vientisumas\Console\HistoryCommand;
use Alyta\Vientisumas\Console\VerifyCommand;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Artisan;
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

            $zone = config('vientisumas.tvarkarastis.laiko_juosta');

            /*
             | Laravel kiekvieną `Schedule::command()` paleidžia atskirame
             | procese, per `Symfony\Component\Process`, o jam reikia
             | `proc_open`. Dalis bendro hostingo jį išjungia, ir tada
             | nepasileidžia nė viena suplanuota užduotis – tyliai, palikdama
             | vieną eilutę logų. `Schedule::call()` vykdo komandą tame
             | pačiame procese ir to nereikalauja, tad kur procesų nėra,
             | einame tuo keliu. Kur yra, lieka atskiras procesas: jis
             | izoliuotas ir nestabdo tvarkaraščio.
             */
            $procesaiGalimi = config('vientisumas.tvarkarastis.atskiras_procesas')
                ?? function_exists('proc_open');

            $at = function (array $args, string $when) use ($schedule, $zone, $procesaiGalimi) {
                if ($procesaiGalimi) {
                    $event = $schedule->command(VerifyCommand::class, $args)->runInBackground();
                } else {
                    // Artisan::call() vėliavas priima raktais, ne „--pilna“ eilutėmis.
                    $veliavos = array_fill_keys($args, true);

                    $event = $schedule->call(static function () use ($veliavos): void {
                        Artisan::call(VerifyCommand::class, $veliavos);
                    });

                    /*
                     | `withoutOverlapping()` be vardo meta išimtį: komandą
                     | jis atpažįsta pati, o uždarinys jokio vardo neturi.
                     | Vardas sudaromas iš vėliavų, kad greitoji ir pilna
                     | patikros turėtų atskirus užraktus – kaip ir tada, kai
                     | jos sukasi atskiruose procesuose.
                     */
                    $event->name('vientisumas'.implode('', $args));
                }

                /*
                 | Kada paleisti, nurodoma dviem būdais: „07:00" yra laikas,
                 | o „0 * * * *" – cron išraiška. Skiriame pagal tarpą, nes
                 | laike jo niekada nebūna, o cron išraiškoje visada yra.
                 */
                $event = str_contains(trim($when), ' ')
                    ? $event->cron(trim($when))
                    : $event->dailyAt($when);

                $event->withoutOverlapping();

                // Be juostos laikas skaičiuojamas programos juosta, o ji
                // dažnai palikta UTC – tada naktinė patikra pataiko į rytą.
                return $zone === null ? $event : $event->timezone((string) $zone);
            };

            foreach ((array) config('vientisumas.tvarkarastis.greita', []) as $when) {
                $at(['--laiskas'], (string) $when);
            }

            $full = config('vientisumas.tvarkarastis.pilna');

            if ($full !== null) {
                $at(['--pilna', '--laiskas'], (string) $full);
            }
        });
    }
}
