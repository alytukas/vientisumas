<?php

namespace Alyta\Vientisumas\Console;

use Alyta\Vientisumas\IntegrityHistory;
use Alyta\Vientisumas\IntegrityManifest;
use Alyta\Vientisumas\Mail\IntegrityReport;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Mail;
use Throwable;

/*
| Palygina failus su manifestu ir, radusi ką nauja, parašo laišką.
|
| Paleidžiama tvarkaraščio (žr. VientisumasServiceProvider) arba ranka.
| Grąžina 1, jei radinių yra – taip ją galima įstatyti ir į CI.
*/
class VerifyCommand extends Command
{
    protected $signature = 'vientisumas:tikrinti
                            {--pilna : skaičiuoti sha256; apie 12 kartų lėčiau}
                            {--laiskas : išsiųsti laišką, jei yra naujų radinių}
                            {--visada : siųsti ir tada, kai nieko naujo}';

    protected $description = 'Patikrina, ar failai atitinka manifestą';

    public function handle(IntegrityManifest $manifest, IntegrityHistory $history): int
    {
        if (! $manifest->exists()) {
            $this->warn('Manifesto nėra: '.$manifest->path());
            $this->line('Surašyk jį: php artisan vientisumas:manifestas');

            // Ne klaida: projektas gali būti dar nepasiruošęs, o cron'as
            // jau sukasi. Kristi dėl to kasdien būtų triukšmas be naudos.
            return self::SUCCESS;
        }

        $result = $manifest->verify((bool) $this->option('pilna'));
        $diff = $history->record($result);

        $this->show($result, $diff);

        if ($this->option('laiskas')) {
            $this->send($result, $diff);
        }

        $total = count($result['nauji']) + count($result['pakeisti']) + count($result['dingę']);

        return $total > 0 ? self::FAILURE : self::SUCCESS;
    }

    private function show(array $result, array $diff): void
    {
        $this->line(sprintf(
            'Tikrinta %d failų per %s s (%s).',
            $result['tikrinta'],
            $result['trukme'],
            $result['pilna'] ? 'su sha256' : 'keliai ir dydžiai',
        ));

        if ($result['nespejo']) {
            $this->warn('Nespėta apeiti visko per '.config('vientisumas.riba_sekundemis').' s.');
        }

        foreach (['nauji' => 'Nauji', 'pakeisti' => 'Pakeisti', 'dingę' => 'Dingę'] as $key => $label) {
            $items = $result[$key];

            if ($items === []) {
                continue;
            }

            $this->newLine();
            $this->line("<fg=red>{$label}: ".count($items).'</>');

            foreach (array_slice($items, 0, 20) as $path) {
                $mark = isset($diff['nauji'][$path]) ? ' <fg=yellow>(nauja)</>' : '';
                $this->line("  {$path}{$mark}");
            }

            if (count($items) > 20) {
                $this->line('  ...ir dar '.(count($items) - 20));
            }
        }

        $this->newLine();

        if ($diff['nauji'] === [] && $result['nauji'] === [] && $result['pakeisti'] === [] && $result['dingę'] === []) {
            $this->info('Viskas atitinka manifestą.');

            return;
        }

        if ($diff['nauji'] !== []) {
            $this->warn('Nuo praeitos patikros atsirado: '.count($diff['nauji']));
        }

        if ($diff['dinge'] !== []) {
            $this->info('Sutvarkyta nuo praeitos patikros: '.count($diff['dinge']));
        }
    }

    private function send(array $result, array $diff): void
    {
        $to = (array) config('vientisumas.pastas.gavejai', []);

        if ($to === []) {
            $this->warn('Gavėjų nėra – nustatyk VIENTISUMAS_PASTAS.');

            return;
        }

        $clean = $result['nauji'] === [] && $result['pakeisti'] === [] && $result['dingę'] === [];

        /*
         | Laiškas tik dėl to, kas nauja. Kol tas pats failas guli vietoje,
         | kartoti nėra prasmės – į kasdien pasikartojantį laišką nustojama
         | žiūrėti maždaug per savaitę.
         */
        $worth = $diff['nauji'] !== []
            || $this->option('visada')
            || ($clean && config('vientisumas.pastas.kai_svaru', false));

        if (! $worth) {
            $this->line('Nieko naujo – laiškas nesiunčiamas.');

            return;
        }

        try {
            Mail::to($to)->send(new IntegrityReport($result, $diff));
            $this->info('Laiškas išsiųstas: '.implode(', ', $to));
        } catch (Throwable $e) {
            // Nepavykęs laiškas neturi nuslėpti paties radinio: konsolėje
            // ir išėjimo kode jis jau yra.
            $this->error('Laiško išsiųsti nepavyko: '.$e->getMessage());
        }
    }
}
