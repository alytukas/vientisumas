<?php

namespace Alyta\Vientisumas\Console;

use Alyta\Vientisumas\IntegrityHistory;
use Illuminate\Console\Command;

/*
| Parodo, kas ir kada buvo pastebėta.
|
| Du vaizdai: kas guli dabar (su pirmo pastebėjimo laiku) ir kas vyko
| anksčiau. Antrasis atsako į klausimą, kurio viena patikra atsakyti
| negali – ar failas atsirado šiandien, ar nuo rugsėjo niekas nežiūrėjo.
*/
class HistoryCommand extends Command
{
    protected $signature = 'vientisumas:istorija
                            {--n=30 : kiek žurnalo eilučių rodyti}
                            {--zurnalas : rodyti tik žurnalą}';

    protected $description = 'Parodo vientisumo radinių istoriją';

    public function handle(IntegrityHistory $history): int
    {
        if (! $this->option('zurnalas')) {
            $this->current($history);
        }

        $this->journal($history);

        return self::SUCCESS;
    }

    private function current(IntegrityHistory $history): void
    {
        $state = $history->state();

        if ($state === []) {
            $this->warn('Istorijos dar nėra – paleisk php artisan vientisumas:tikrinti');

            return;
        }

        $this->line('Paskutinė patikra: '.$this->when($state['tikrinta'] ?? '')
            .($state['pilna'] ?? false ? ' (pilna)' : ''));

        $found = $state['radiniai'] ?? [];

        if ($found === []) {
            $this->info('Radinių nėra.');
            $this->newLine();

            return;
        }

        $this->newLine();
        $this->line('<fg=red>Radiniai: '.count($found).'</>');

        $rows = [];

        foreach ($found as $path => $info) {
            $rows[] = [$info['tipas'] ?? '', $this->when($info['nuo'] ?? ''), $path];
        }

        $this->table(['Kas', 'Nuo', 'Kelias'], array_slice($rows, 0, 50));

        if (count($rows) > 50) {
            $this->line('...ir dar '.(count($rows) - 50));
        }

        $this->newLine();
    }

    private function journal(IntegrityHistory $history): void
    {
        $log = $history->log((int) $this->option('n'));

        if ($log === []) {
            return;
        }

        $this->line('Žurnalas:');

        foreach ($log as $row) {
            $event = match ($row['ivykis'] ?? '') {
                'atsirado' => '<fg=red>atsirado  </>',
                'dingo' => '<fg=green>dingo     </>',
                'pasikeite' => '<fg=yellow>pasikeitė </>',
                'manifestas' => '<fg=blue>manifestas</>',
                default => '          ',
            };

            $this->line(sprintf(
                '  %s  %s  %s',
                $this->when($row['kada'] ?? ''),
                $event,
                $row['kelias'] ?: '– surašytas iš naujo',
            ));
        }
    }

    private function when(string $iso): string
    {
        $time = strtotime($iso);

        return $time === false ? '?' : date('Y-m-d H:i', $time);
    }
}
