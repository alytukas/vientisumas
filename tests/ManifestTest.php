<?php

use Alyta\Vientisumas\IntegrityManifest;

/*
| Manifesto testai.
|
| Klausimas, į kurį jie atsako: ar patikra tikrai pamato tai, dėl ko
| visa tai daroma – svetimą failą, prirašytą kodą, dingusį failą.
*/

it('tyli, kai failai nepaliesti', function () {
    $server = serveris();
    $manifest = uzrakinti($server);

    $result = $manifest->verify();

    expect($result['nauji'])->toBe([])
        ->and($result['pakeisti'])->toBe([])
        ->and($result['dingę'])->toBe([])
        ->and($result['tikrinta'])->toBe(4);
});

it('pagauna failą, kurio manifeste nebuvo', function () {
    $server = serveris();
    $manifest = uzrakinti($server);

    file_put_contents($server['saknis'].'/public/shell.php', '<?php eval($_POST[0]);');

    expect($manifest->verify()['nauji'])->toBe(['public/shell.php']);
});

it('pagauna prirašytą kodą iš dydžio, be sha256', function () {
    $server = serveris();
    $manifest = uzrakinti($server);

    file_put_contents(
        $server['saknis'].'/app/routes/web.php',
        "\n// <?php eval(\$_GET[0]);",
        FILE_APPEND,
    );

    $result = $manifest->verify();

    expect($result['pakeisti'])->toBe(['app/routes/web.php'])
        ->and($result['pilna'])->toBeFalse();
});

it('pagauna ištrintą failą', function () {
    $server = serveris();
    $manifest = uzrakinti($server);

    unlink($server['saknis'].'/app/vendor/acme/lib.php');

    expect($manifest->verify()['dingę'])->toBe(['app/vendor/acme/lib.php']);
});

it('to paties dydžio pakeitimą randa tik pilna patikra', function () {
    $server = serveris();
    $manifest = uzrakinti($server);

    $path = $server['saknis'].'/public/robots.txt';
    file_put_contents($path, str_pad('Disallow: /', strlen((string) file_get_contents($path)), ' '));

    expect($manifest->verify()['pakeisti'])->toBe([])
        ->and($manifest->verify(full: true)['pakeisti'])->toBe(['public/robots.txt']);
});

it('savęs manifestas nelaiko radiniu', function () {
    $server = serveris();
    $manifest = uzrakinti($server);

    // Manifestas guli app/ šakoje, tad patikra jį mato – bet skųstis neturi.
    expect(is_file($server['manifestas']))->toBeTrue()
        ->and($manifest->verify()['nauji'])->toBe([]);
});

it('nerodo to, kas įrašyta į ignoruojamus', function () {
    $server = serveris();
    $manifest = uzrakinti($server);

    mkdir($server['saknis'].'/app/storage/logs', 0777, true);
    file_put_contents($server['saknis'].'/app/storage/logs/laravel.log', 'klaida');

    expect($manifest->verify()['nauji'])->toBe(['app/storage/logs/laravel.log']);

    config()->set('vientisumas.ignoruoti', ['app/storage/*']);

    expect($manifest->verify()['nauji'])->toBe([]);
});

it('neapeina įdėtos šaknies du kartus', function () {
    /*
     | Bendrame hostinge `laravel/` guli docroot'o VIDUJE. Be šakos
     | nukirpimo visas medis pasirodytų dar kartą kaip `public/laravel/...`,
     | o manifeste tokių raktų nėra.
     */
    $root = sys_get_temp_dir().'/vientisumas-'.bin2hex(random_bytes(6));
    mkdir($root.'/laravel/routes', 0777, true);
    file_put_contents($root.'/laravel/routes/web.php', "<?php\n");
    file_put_contents($root.'/index.php', "<?php\n");

    $roots = ['app' => $root.'/laravel', 'public' => $root];
    config()->set('vientisumas.saknys', $roots);
    config()->set('vientisumas.manifestas', $root.'/laravel/manifest.txt');

    $manifest = app(IntegrityManifest::class)
        ->usingManifest($root.'/laravel/manifest.txt')
        ->usingRoots($roots);

    file_put_contents($root.'/laravel/manifest.txt', $manifest->buildFromProject());

    $result = $manifest->verify();

    expect($result['nauji'])->toBe([])
        ->and($result['tikrinta'])->toBe(2);

    // Ir vis dėlto docroot'e paliktą failą pamato.
    file_put_contents($root.'/shell.php', '<?php');

    expect($manifest->verify()['nauji'])->toBe(['public/shell.php']);
});

it('surašo manifestą iš paruošto diegimo katalogo', function () {
    $server = serveris();
    $release = sys_get_temp_dir().'/vientisumas-release-'.bin2hex(random_bytes(6));
    kopijuoti($server['saknis'], $release);

    config()->set('vientisumas.saknys', $server['saknys']);
    config()->set('vientisumas.manifestas', $server['manifestas']);

    $manifest = app(IntegrityManifest::class)
        ->usingManifest($server['manifestas'])
        ->usingRoots($server['saknys']);

    $content = $manifest->build($release);

    expect($content)->toContain('app/routes/web.php')
        ->toContain('public/index.php')
        ->and(substr_count($content, "\n"))->toBe(4);
});

it('pasako, kur diegimo kataloge dėti manifestą', function () {
    $server = serveris();
    uzrakinti($server);

    expect(app(IntegrityManifest::class)
        ->usingManifest($server['manifestas'])
        ->usingRoots($server['saknys'])
        ->manifestKey())->toBe('app/manifest.txt');
});

it('praneša manifesto būklę', function () {
    $server = serveris();
    $manifest = uzrakinti($server);

    $info = $manifest->info();

    expect($info['yra'])->toBeTrue()
        ->and($info['failu'])->toBe(4)
        ->and($info['suma'])->toHaveLength(16);
});

it('nekrenta, kai manifesto dar nėra', function () {
    $server = serveris();

    $manifest = app(IntegrityManifest::class)
        ->usingManifest($server['manifestas'])
        ->usingRoots($server['saknys']);

    expect($manifest->exists())->toBeFalse()
        ->and($manifest->info())->toBe(['yra' => false])
        // Be manifesto viskas yra „nauja" – ir tai teisingas atsakymas.
        ->and($manifest->verify()['nauji'])->toHaveCount(4);
});
