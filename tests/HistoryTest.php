<?php

use Alyta\Vientisumas\IntegrityHistory;

/*
| Istorijos testai.
|
| Istorija egzistuoja dėl vienos priežasties: patikra pati savaime
| atminties neturi, tad be jos tas pats laiškas keliautų po kelis kartus
| per parą. Čia tikrinama būtent ta atmintis.
*/

function istorija(): IntegrityHistory
{
    return app(IntegrityHistory::class)->usingDirectory(
        sys_get_temp_dir().'/vientisumas-istorija-'.bin2hex(random_bytes(6)),
    );
}

function patikra(array $nauji = [], array $pakeisti = [], array $dinge = [], bool $nespejo = false): array
{
    return [
        'nauji' => $nauji,
        'pakeisti' => $pakeisti,
        'dingę' => $dinge,
        'tikrinta' => 10,
        'trukme' => 0.1,
        'nespejo' => $nespejo,
        'pilna' => false,
    ];
}

it('pirmą kartą viskas yra nauja', function () {
    $history = istorija();

    $diff = $history->record(patikra(nauji: ['public/shell.php']));

    expect($diff['nauji'])->toBe(['public/shell.php' => 'naujas'])
        ->and($diff['dinge'])->toBe([]);
});

it('antrą kartą to paties radinio nebelaiko nauju', function () {
    $history = istorija();
    $result = patikra(nauji: ['public/shell.php']);

    $history->record($result);
    $diff = $history->record($result);

    expect($diff['nauji'])->toBe([])
        ->and($diff['visi'])->toHaveKey('public/shell.php');
});

it('įsimena, kada radinys pirmą kartą pastebėtas', function () {
    $history = istorija();
    $result = patikra(nauji: ['public/shell.php']);

    $history->record($result);
    $first = $history->firstSeen('public/shell.php');

    sleep(1);
    $history->record($result);

    expect($history->firstSeen('public/shell.php'))->toBe($first);
});

it('pažymi, kai radinys dingsta', function () {
    $history = istorija();

    $history->record(patikra(nauji: ['public/shell.php']));
    $diff = $history->record(patikra());

    expect($diff['dinge'])->toBe(['public/shell.php'])
        ->and($history->state()['radiniai'])->toBe([]);
});

it('nespėjus apeiti visko, senų radinių nenurašo', function () {
    /*
     | Nutraukta patikra mato tik dalį failų. Palaikyti „dingo" tokiu
     | atveju reikštų pranešti, kad webshell'as sutvarkytas, nors jo
     | tiesiog nespėta aplankyti.
     */
    $history = istorija();

    $history->record(patikra(nauji: ['public/shell.php']));
    $diff = $history->record(patikra(nespejo: true));

    expect($diff['dinge'])->toBe([])
        ->and($history->state()['radiniai'])->toHaveKey('public/shell.php');
});

it('pastebi, kai radinys pakeičia pobūdį', function () {
    $history = istorija();

    $history->record(patikra(nauji: ['app/config/app.php']));
    $history->record(patikra(pakeisti: ['app/config/app.php']));

    $log = $history->log();

    expect($log[0]['ivykis'])->toBe('pasikeite')
        ->and($log[0]['tipas'])->toBe('pakeistas');
});

it('rašo žurnalą naujausiu į viršų', function () {
    $history = istorija();

    $history->record(patikra(nauji: ['a.php']));
    $history->record(patikra(nauji: ['a.php', 'b.php']));

    $log = $history->log();

    expect($log[0]['kelias'])->toBe('b.php')
        ->and($log[1]['kelias'])->toBe('a.php');
});

it('surašius manifestą iš naujo, radinius pamiršta', function () {
    $history = istorija();

    $history->record(patikra(nauji: ['public/shell.php']));
    $history->reset();

    expect($history->state())->toBe([])
        ->and($history->log()[0]['ivykis'])->toBe('manifestas');
});

it('nukerpa per ilgą žurnalą', function () {
    config()->set('vientisumas.istorija.ilgis', 5);
    $history = istorija();

    foreach (range(1, 12) as $i) {
        $history->record(patikra(nauji: ["failas-{$i}.php"]));
    }

    expect($history->log(100))->toHaveCount(5);
});
