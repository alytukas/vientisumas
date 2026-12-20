<?php

namespace Alyta\Vientisumas;

use Generator;
use RecursiveCallbackFilterIterator;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use SplFileInfo;

/*
| Failų vientisumo manifestas.
|
| Klausimas, į kurį jis atsako: ar serveryje guli tiksliai tie failai,
| kurie ten buvo padėti?
|
| Ko jis NEPADARO: tai liudijimas, o ne apsauga. Užpuolikas, galintis
| rašyti failus, gali perrašyti ir manifestą. Realiai dauguma užkrėtimų
| yra automatiniai ir to netikrina, bet pažadėti daugiau būtų melas.
| Todėl manifestas turi gulėti ten, kur jo nepasiekia naršyklė.
*/
class IntegrityManifest
{
    private ?string $path = null;

    /** @var array<string, string>|null */
    private ?array $roots = null;

    /**
     * Surašo manifestą iš paruošto diegimo katalogo.
     *
     | Katalogo pakatalogiai turi vadintis taip pat, kaip `saknys` raktai:
     | `release/app/...` tampa `app/...`. Taip manifestas surašomas dar CI
     | mašinoje, prieš suspaudžiant archyvą, ir keliauja kartu su failais,
     | kuriuos aprašo.
     |
     | Formatas – po eilutę failui, kaip `sha256sum`:
     |     <sha256> <dydis> <kelias>
     |
     | Tekstas, o ne JSON, sąmoningai: 10 000 eilučių JSON reikia pirma
     | visą sukelti į atmintį, o eilutes galima skaityti po vieną. Be to
     | tokį failą gali palyginti ir ranka.
     */
    public function build(string $releaseDir): string
    {
        $releaseDir = $this->normalize((string) realpath($releaseDir));
        $lines = [];

        foreach ($this->walk($releaseDir) as $file) {
            $path = $this->normalize($file->getPathname());
            $key = ltrim(substr($path, strlen($releaseDir)), '/');

            if ($this->isManifestKey($key)) {
                continue;
            }

            $lines[] = hash_file('sha256', $path).' '.$file->getSize().' '.$key;
        }

        sort($lines);

        return implode("\n", $lines)."\n";
    }

    /**
     * Surašo manifestą iš gyvo projekto – tokio, koks jis dabar yra.
     *
     | Skirtas projektams be diegimo archyvo: nusikopijavai kodą, įsitikinai,
     | kad viskas tvarkoje, ir pasakei „nuo šiol tokia būsena teisinga".
     |
     | Praleidžiama tai, ką praleidžia ir patikra – kitaip pirmas pat
     | `storage/` įrašas atrodytų kaip pakeitimas.
     */
    public function buildFromProject(): string
    {
        $lines = [];

        foreach ($this->eachFile() as [$key, $file]) {
            if ($this->ignored($key)) {
                continue;
            }

            $lines[] = hash_file('sha256', $this->normalize($file->getPathname()))
                .' '.$file->getSize().' '.$key;
        }

        sort($lines);

        return implode("\n", $lines)."\n";
    }

    /**
     * Palygina esamus failus su manifestu.
     *
     * @param  array<string, string>|null  $roots  kitos šaknys (testams)
     * @return array{
     *     nauji: list<string>, dingę: list<string>, pakeisti: list<string>,
     *     tikrinta: int, trukme: float, nespejo: bool, pilna: bool
     * }
     */
    public function verify(bool $full = false, ?array $roots = null): array
    {
        $started = microtime(true);
        $limit = (float) config('vientisumas.riba_sekundemis', 60);

        $expected = $this->read();
        $seen = [];
        $changed = [];
        $new = [];
        $checked = 0;
        $ranOut = false;

        foreach ($this->eachFile($roots) as [$key, $file]) {
            if (microtime(true) - $started > $limit) {
                $ranOut = true;
                break;
            }

            if ($this->ignored($key)) {
                continue;
            }

            $checked++;

            if (! isset($expected[$key])) {
                // Failas, kurio manifeste nebuvo. Būtent čia pasimato webshell'as.
                $new[] = $key;

                continue;
            }

            $seen[$key] = true;
            [$hash, $size] = $expected[$key];

            /*
             | Pirma dydis – jis gaunamas veltui, nes katalogo apėjimas jį
             | jau nuskaitė. Prirašytas kodas failą pailgina, tad dauguma
             | pakeitimų matyti iš karto.
             |
             | Maiša skaičiuojama tik tada, kai dydis sutampa ir prašoma
             | pilnos patikros: 10 000 failų perskaitymas trunka minutes,
             | o apėjimas be jų – sekundes.
             */
            if ((int) $size !== $file->getSize()) {
                $changed[] = $key;

                continue;
            }

            if ($full && hash_file('sha256', $this->normalize($file->getPathname())) !== $hash) {
                $changed[] = $key;
            }
        }

        // Nespėjus apeiti visko, „dingę" būtų melas: nematytas dar nereiškia nesančio.
        $missing = $ranOut ? [] : array_values(array_diff(array_keys($expected), array_keys($seen)));

        sort($new);
        sort($changed);
        sort($missing);

        return [
            'nauji' => $new,
            'dingę' => array_values(array_filter($missing, fn (string $k): bool => ! $this->ignored($k))),
            'pakeisti' => $changed,
            'tikrinta' => $checked,
            'trukme' => round(microtime(true) - $started, 1),
            'nespejo' => $ranOut,
            'pilna' => $full,
        ];
    }

    /** Ar manifestas apskritai yra. */
    public function exists(): bool
    {
        return is_file($this->path());
    }

    public function path(): string
    {
        return $this->path ?? (string) config('vientisumas.manifestas', base_path('manifest.txt'));
    }

    /** Kitas manifesto kelias – naudojama testuose ir generuojant. */
    public function usingManifest(string $path): static
    {
        $this->path = $path;

        return $this;
    }

    /** Kitos šaknys – naudojama testuose. */
    public function usingRoots(array $roots): static
    {
        $this->roots = $roots;

        return $this;
    }

    /** Kada manifestas sukurtas ir kokia jo paties suma. */
    public function info(): array
    {
        if (! $this->exists()) {
            return ['yra' => false];
        }

        return [
            'yra' => true,
            'failu' => count($this->read()),
            'sukurtas' => date('Y-m-d H:i', (int) filemtime($this->path())),
            'suma' => substr((string) hash_file('sha256', $this->path()), 0, 16),
        ];
    }

    /**
     * Visi failai visose šaknyse, po vieną, su jau paruoštu raktu.
     *
     | Čia gyvena vienintelė vieta, kur raktas susiejamas su failu – tad
     | manifesto surašymas ir patikra negali išsiskirti.
     *
     * @param  array<string, string>|null  $roots
     * @return Generator<array{0: string, 1: SplFileInfo}>
     */
    private function eachFile(?array $roots = null): Generator
    {
        /*
         | Visus kelius suvienodiname iš karto: Windows'e sys_get_temp_dir()
         | grąžina kelią su „\", o getPathname() – mišrų. Nesuvienodinus
         | šakų nukirpimas tyliai nesuveiktų.
         */
        $all = array_map(fn (string $r): string => $this->normalize($r), $roots ?? $this->roots());

        foreach ($all as $prefix => $root) {
            /*
             | Jei viena šaknis guli kitos viduje (docroot'e – `laravel/`),
             | be šito ji būtų apeita du kartus: kartą kaip `app/...`,
             | kartą kaip `public/laravel/...`. Antrųjų manifeste nėra, tad
             | visas medis pasirodytų kaip nauji failai.
             */
            $nested = array_values(array_filter(
                $all,
                fn (string $other): bool => $other !== $root && str_starts_with($other.'/', $root.'/'),
            ));

            foreach ($this->walk($root, $nested) as $file) {
                $path = $this->normalize($file->getPathname());

                yield [$prefix.'/'.ltrim(substr($path, strlen($root)), '/'), $file];
            }
        }
    }

    /**
     * Perskaito manifestą.
     *
     * @return array<string, array{0: string, 1: string}>
     */
    private function read(): array
    {
        $out = [];
        $handle = @fopen($this->path(), 'r');

        if ($handle === false) {
            return $out;
        }

        while (($line = fgets($handle)) !== false) {
            // <sha256> <dydis> <kelias> – kelyje gali būti tarpų, tad tik 3 dalys.
            $parts = explode(' ', rtrim($line, "\r\n"), 3);

            if (count($parts) === 3) {
                $out[$parts[2]] = [$parts[0], $parts[1]];
            }
        }

        fclose($handle);

        return $out;
    }

    /** @return array<string, string> */
    private function roots(): array
    {
        if ($this->roots !== null) {
            return $this->roots;
        }

        $roots = (array) config('vientisumas.saknys', []);

        return $roots !== [] ? $roots : ['app' => base_path()];
    }

    /**
     * Manifesto kelias, išreikštas manifesto raktu.
     *
     | Savęs manifestas aprašyti negali, tad patikra jį matytų kaip failą,
     | kurio sąraše nėra. Skaičiuojama iš tikro kelio, o ne iš įrašyto
     | šablono: taip apsirikti nebėra kur, kur bedėtum manifestą.
     |
     | `null` reiškia, kad manifestas guli už visų šaknų – tada patikra
     | jo ir taip nepamatys.
     */
    public function manifestKey(): ?string
    {
        $manifest = $this->normalize($this->path());

        foreach ($this->roots() as $prefix => $root) {
            $root = $this->normalize($root);

            if (str_starts_with($manifest, $root.'/')) {
                return $prefix.'/'.ltrim(substr($manifest, strlen($root)), '/');
            }
        }

        return null;
    }

    private function isManifestKey(string $key): bool
    {
        return $key === $this->manifestKey();
    }

    private function ignored(string $key): bool
    {
        if ($this->isManifestKey($key)) {
            return true;
        }

        foreach ((array) config('vientisumas.ignoruoti', []) as $pattern) {
            if (fnmatch($pattern, $key)) {
                return true;
            }
        }

        return false;
    }

    private function normalize(string $path): string
    {
        return rtrim(str_replace('\\', '/', $path), '/');
    }

    /**
     * @param  list<string>  $skip  katalogai, į kuriuos neiti
     * @return Generator<SplFileInfo>
     */
    private function walk(string $dir, array $skip = []): Generator
    {
        if (! is_dir($dir)) {
            return;
        }

        $inner = new RecursiveDirectoryIterator($dir, RecursiveDirectoryIterator::SKIP_DOTS);

        if ($skip !== []) {
            // Nukerpame šaką čia, o ne filtruojame vėliau: taip jos turinys
            // apskritai neskaitomas nuo disko.
            $inner = new RecursiveCallbackFilterIterator(
                $inner,
                function (SplFileInfo $current) use ($skip): bool {
                    return ! in_array($this->normalize($current->getPathname()), $skip, true);
                },
            );
        }

        $iterator = new RecursiveIteratorIterator($inner, RecursiveIteratorIterator::LEAVES_ONLY);

        foreach ($iterator as $file) {
            if ($file instanceof SplFileInfo && $file->isFile()) {
                yield $file;
            }
        }
    }
}
