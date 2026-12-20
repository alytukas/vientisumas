<?php

namespace Alyta\Vientisumas;

/*
| Radinių istorija.
|
| Patikra pati savaime atminties neturi: kol failas guli vietoje, ji
| kaskart sako tą patį. Dėl to be istorijos laiškas atkeliautų po kelis
| kartus per parą, o į tokius greitai nustojama žiūrėti.
|
| Istorija įsimena, KADA radinys pasirodė, ir leidžia atsakyti į du
| klausimus, į kuriuos viena patikra atsakyti negali:
|
|   - kas nauja nuo praeito karto (tik dėl to siunčiamas laiškas);
|   - kada tas failas atsirado (ar prieš valandą, ar guli nuo rugsėjo).
|
| Laikoma failuose, ne duomenų bazėje: migracijų nereikia, o patikra
| veikia net tada, kai duomenų bazė neprieinama.
*/
class IntegrityHistory
{
    public const STATE = 'bukle.json';

    public const LOG = 'zurnalas.jsonl';

    private ?string $dir = null;

    /** Kitas katalogas – naudojama testuose. */
    public function usingDirectory(string $dir): static
    {
        $this->dir = $dir;

        return $this;
    }

    public function directory(): string
    {
        return $this->dir ?? (string) config(
            'vientisumas.istorija.katalogas',
            storage_path('app/vientisumas'),
        );
    }

    /**
     * Įrašo patikros rezultatą ir pasako, kas pasikeitė nuo praeito karto.
     *
     * @param  array{nauji: list<string>, dingę: list<string>, pakeisti: list<string>, nespejo: bool, pilna: bool}  $result
     * @return array{nauji: array<string, string>, dinge: list<string>, visi: array<string, array{tipas: string, nuo: string}>}
     */
    public function record(array $result): array
    {
        $now = date('c');
        $before = $this->state()['radiniai'] ?? [];

        $found = [];
        foreach (['nauji' => 'naujas', 'pakeisti' => 'pakeistas', 'dingę' => 'dinges'] as $group => $type) {
            foreach ($result[$group] ?? [] as $path) {
                $found[$path] = $type;
            }
        }

        $after = [];
        $fresh = [];
        $events = [];

        foreach ($found as $path => $type) {
            $known = $before[$path] ?? null;

            if ($known === null) {
                $fresh[$path] = $type;
                $events[] = ['ivykis' => 'atsirado', 'tipas' => $type, 'kelias' => $path];
                $after[$path] = ['tipas' => $type, 'nuo' => $now];

                continue;
            }

            // Tas pats failas, bet kitaip negerai – pvz. buvo naujas, dabar pakeistas.
            if (($known['tipas'] ?? '') !== $type) {
                $events[] = ['ivykis' => 'pasikeite', 'tipas' => $type, 'kelias' => $path];
            }

            $after[$path] = ['tipas' => $type, 'nuo' => $known['nuo'] ?? $now];
        }

        /*
         | Nespėjus apeiti visko, dingusių radinių sąrašas yra dalinis:
         | neaplankytas dar nereiškia sutvarkyto. Tokiu atveju įsimename
         | tik tai, kas nauja, o seno nenurašome.
         */
        $gone = [];

        if ($result['nespejo'] ?? false) {
            $after += $before;
        } else {
            $gone = array_values(array_diff(array_keys($before), array_keys($found)));

            foreach ($gone as $path) {
                $events[] = [
                    'ivykis' => 'dingo',
                    'tipas' => $before[$path]['tipas'] ?? '',
                    'kelias' => $path,
                ];
            }
        }

        ksort($after);

        $this->write(self::STATE, json_encode([
            'tikrinta' => $now,
            'pilna' => (bool) ($result['pilna'] ?? false),
            'nespejo' => (bool) ($result['nespejo'] ?? false),
            'radiniai' => $after,
        ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));

        $this->append($events, $now);

        return ['nauji' => $fresh, 'dinge' => $gone, 'visi' => $after];
    }

    /** Paskutinė įrašyta būklė. */
    public function state(): array
    {
        $raw = @file_get_contents($this->path(self::STATE));

        if ($raw === false) {
            return [];
        }

        $data = json_decode($raw, true);

        return is_array($data) ? $data : [];
    }

    /**
     * Kada radinys pirmą kartą pastebėtas.
     *
     | Būtent dėl šito istorija ir reikalinga: pamatęs sąrašą nori žinoti,
     | ar failas atsirado šiandien, ar guli nuo tada, kai niekas nežiūrėjo.
     */
    public function firstSeen(string $path): ?string
    {
        return $this->state()['radiniai'][$path]['nuo'] ?? null;
    }

    /**
     * Žurnalo eilutės, naujausios viršuje.
     *
     * @return list<array{kada: string, ivykis: string, tipas: string, kelias: string}>
     */
    public function log(int $limit = 50): array
    {
        $raw = @file($this->path(self::LOG), FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);

        if ($raw === false) {
            return [];
        }

        $out = [];

        foreach (array_reverse($raw) as $line) {
            $row = json_decode($line, true);

            if (is_array($row)) {
                $out[] = $row;
            }

            if (count($out) >= $limit) {
                break;
            }
        }

        return $out;
    }

    /**
     * Pamiršta esamus radinius, žurnalo nepaliesdama.
     *
     | Kviečiama surašius naują manifestą: nuo tos akimirkos senieji
     | radiniai nebėra radiniai, nes pasikeitė pats matas.
     */
    public function reset(): void
    {
        $this->append([['ivykis' => 'manifestas', 'tipas' => '', 'kelias' => '']], date('c'));

        @unlink($this->path(self::STATE));
    }

    public function path(string $file): string
    {
        return rtrim(str_replace('\\', '/', $this->directory()), '/').'/'.$file;
    }

    /** @param  list<array{ivykis: string, tipas: string, kelias: string}>  $events */
    private function append(array $events, string $now): void
    {
        if ($events === []) {
            return;
        }

        $lines = '';

        foreach ($events as $event) {
            $lines .= json_encode(
                ['kada' => $now] + $event,
                JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE,
            )."\n";
        }

        $this->ensureDirectory();
        @file_put_contents($this->path(self::LOG), $lines, FILE_APPEND | LOCK_EX);

        $this->trim();
    }

    /** Nukerpa žurnalą, kad jis neaugtų be galo. */
    private function trim(): void
    {
        $max = (int) config('vientisumas.istorija.ilgis', 2000);

        if ($max <= 0) {
            return;
        }

        $lines = @file($this->path(self::LOG), FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);

        if ($lines === false || count($lines) <= $max) {
            return;
        }

        @file_put_contents(
            $this->path(self::LOG),
            implode("\n", array_slice($lines, -$max))."\n",
            LOCK_EX,
        );
    }

    private function write(string $file, string $contents): void
    {
        $this->ensureDirectory();
        @file_put_contents($this->path($file), $contents, LOCK_EX);
    }

    private function ensureDirectory(): void
    {
        $dir = $this->directory();

        if (! is_dir($dir)) {
            @mkdir($dir, 0775, true);
        }
    }
}
