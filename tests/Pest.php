<?php

use Alyta\Vientisumas\IntegrityManifest;
use Alyta\Vientisumas\Tests\TestCase;

uses(TestCase::class)->in(__DIR__);

/**
 * Pastato netikrą „serverį": katalogą su `app/` ir `public/` šakomis.
 *
 | Tikros šaknys netinka – lokaliai tame pačiame kataloge guli dar ir
 | `node_modules`, `.git`, `tests`, kurių diegimo archyve nebūna, tad
 | viskas atrodytų kaip nauji failai.
 *
 * @param  array<string, string>  $files  kelias => turinys
 * @return array{saknys: array<string, string>, manifestas: string, saknis: string}
 */
function serveris(array $files = []): array
{
    $root = sys_get_temp_dir().'/vientisumas-'.bin2hex(random_bytes(6));

    $files = $files ?: [
        'app/routes/web.php' => "<?php // marsrutai\n",
        'app/vendor/acme/lib.php' => "<?php // biblioteka\n",
        'public/index.php' => "<?php // ikelties taskas\n",
        'public/robots.txt' => "User-agent: *\n",
    ];

    foreach ($files as $path => $contents) {
        $full = $root.'/'.$path;
        @mkdir(dirname($full), 0777, true);
        file_put_contents($full, $contents);
    }

    return [
        'saknis' => $root,
        'saknys' => ['app' => $root.'/app', 'public' => $root.'/public'],
        'manifestas' => $root.'/app/manifest.txt',
    ];
}

/** Surašo manifestą iš pastatyto „serverio" ir grąžina paruoštą servisą. */
function uzrakinti(array $server): IntegrityManifest
{
    $manifest = app(IntegrityManifest::class)
        ->usingManifest($server['manifestas'])
        ->usingRoots($server['saknys']);

    config()->set('vientisumas.saknys', $server['saknys']);
    config()->set('vientisumas.manifestas', $server['manifestas']);

    file_put_contents($server['manifestas'], $manifest->buildFromProject());

    return $manifest;
}

/** Rekursyvus kopijavimas – reikia manifesto iš „release" katalogo testui. */
function kopijuoti(string $from, string $to): void
{
    @mkdir($to, 0777, true);

    foreach (scandir($from) ?: [] as $entry) {
        if ($entry === '.' || $entry === '..') {
            continue;
        }

        is_dir($from.'/'.$entry)
            ? kopijuoti($from.'/'.$entry, $to.'/'.$entry)
            : copy($from.'/'.$entry, $to.'/'.$entry);
    }
}
