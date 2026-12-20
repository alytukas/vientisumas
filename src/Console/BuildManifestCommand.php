<?php

namespace Alyta\Vientisumas\Console;

use Alyta\Vientisumas\IntegrityHistory;
use Alyta\Vientisumas\IntegrityManifest;
use Illuminate\Console\Command;

/*
| Surašo vientisumo manifestą.
|
| Du būdai, nes projektai diegiami nevienodai:
|
|   php artisan vientisumas:manifestas release
|       Iš paruošto diegimo katalogo. Paleidžiama CI'uje po to, kai
|       archyvo turinys jau sudėtas, bet dar nesuspaustas – taip
|       manifestas keliauja kartu su failais, kuriuos aprašo.
|
|   php artisan vientisumas:manifestas
|       Iš gyvo projekto, tokio, koks jis dabar yra. Skirta projektams
|       be CI: įsitikinai, kad serveryje viskas tvarkoje, ir pasakei
|       „nuo šiol tokia būsena teisinga".
*/
class BuildManifestCommand extends Command
{
    protected $signature = 'vientisumas:manifestas
                            {katalogas? : paruoštas diegimo katalogas; be jo – dabartinė projekto būklė}';

    protected $description = 'Surašo failų kontrolinių sumų manifestą';

    public function handle(IntegrityManifest $manifest, IntegrityHistory $history): int
    {
        $dir = $this->argument('katalogas');

        return $dir === null
            ? $this->fromProject($manifest, $history)
            : $this->fromRelease($manifest, (string) $dir);
    }

    /** Iš gyvo projekto – rašoma ten, kur rodo konfigūracija. */
    private function fromProject(IntegrityManifest $manifest, IntegrityHistory $history): int
    {
        if ($manifest->exists() && ! $this->confirmOverwrite($manifest->path())) {
            return self::FAILURE;
        }

        $content = $manifest->buildFromProject();

        if (! $this->put($manifest->path(), $content)) {
            return self::FAILURE;
        }

        /*
         | Pasikeitus matui, senieji radiniai nebėra radiniai – antraip
         | istorija rodytų failus, kurie ką tik buvo įteisinti.
         */
        $history->reset();

        $this->report($content, $manifest->path());

        return self::SUCCESS;
    }

    /** Iš diegimo katalogo – rašoma į patį katalogą, kad keliautų su archyvu. */
    private function fromRelease(IntegrityManifest $manifest, string $dir): int
    {
        if (! is_dir($dir)) {
            $this->error("Nėra katalogo: {$dir}");

            return self::FAILURE;
        }

        $key = $manifest->manifestKey();

        if ($key === null) {
            $this->error('Manifestas sukonfigūruotas už visų šaknų ribų – '
                .'nežinau, kur jį dėti diegimo kataloge.');

            return self::FAILURE;
        }

        $target = rtrim(str_replace('\\', '/', $dir), '/').'/'.$key;

        if (! is_dir(dirname($target))) {
            $this->error('Nerandu '.dirname($key).'/ – ar tikrai paruoštas katalogas?');

            return self::FAILURE;
        }

        $content = $manifest->build($dir);

        if (! $this->put($target, $content)) {
            return self::FAILURE;
        }

        $this->report($content, $target);

        return self::SUCCESS;
    }

    private function confirmOverwrite(string $path): bool
    {
        if ($this->option('no-interaction')) {
            return true;
        }

        $this->warn("Manifestas jau yra: {$path}");
        $this->line('Perrašius bus įteisinta DABARTINĖ failų būklė – jei serveris');
        $this->line('jau užkrėstas, kenkėjas taps teisėtu failu.');

        return $this->confirm('Tęsti?', false);
    }

    private function put(string $path, string $content): bool
    {
        if (@file_put_contents($path, $content) === false) {
            $this->error("Nepavyko įrašyti: {$path}");

            return false;
        }

        return true;
    }

    private function report(string $content, string $path): void
    {
        $this->info(sprintf(
            'Manifestas: %d failų, %s KB, suma %s',
            substr_count($content, "\n"),
            round(strlen($content) / 1024),
            substr(hash('sha256', $content), 0, 16),
        ));

        $this->line("  {$path}");
    }
}
