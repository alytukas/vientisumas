<?php

use Alyta\Vientisumas\IntegrityHistory;
use Alyta\Vientisumas\IntegrityManifest;
use Alyta\Vientisumas\Mail\IntegrityReport;
use Illuminate\Console\Scheduling\CallbackEvent;
use Illuminate\Console\Scheduling\Event;
use Illuminate\Console\Scheduling\Schedule;

/*
| Laiško ir tvarkaraščio testai.
|
| Laiškas renderinamas iš tikrųjų: Blade klaida pasimatytų tik tada, kai
| serveryje jau yra ko pranešti – t. y. pačiu blogiausiu metu.
*/

function ataskaita(array $nauji = [], array $pakeisti = [], array $dinge = [], array $diff = []): IntegrityReport
{
    return new IntegrityReport([
        'nauji' => $nauji,
        'pakeisti' => $pakeisti,
        'dingę' => $dinge,
        'tikrinta' => 7251,
        'trukme' => 0.6,
        'nespejo' => false,
        'pilna' => false,
    ], $diff);
}

it('renderina laišką su radiniais', function () {
    $mail = ataskaita(
        nauji: ['public/shell.php'],
        pakeisti: ['app/config/app.php'],
        diff: [
            'nauji' => ['public/shell.php' => 'naujas'],
            'visi' => [
                'public/shell.php' => ['tipas' => 'naujas', 'nuo' => '2026-12-20T06:00:00+00:00'],
                'app/config/app.php' => ['tipas' => 'pakeistas', 'nuo' => '2026-12-01T09:00:00+00:00'],
            ],
        ],
    );

    $html = $mail->render();

    expect($html)->toContain('public/shell.php')
        ->toContain('app/config/app.php')
        ->toContain('Nauja nuo praeitos patikros')
        // Senesnis radinys turi rodyti, kad guli nuo gruodžio 1-os.
        ->toContain('2026-12-01 09:00')
        ->toContain('7 251');
});

it('renderina švarų laišką', function () {
    $html = ataskaita()->render();

    expect($html)->toContain('Failai nepaliesti')
        ->toContain('Viskas atitinka manifestą');
});

it('antraštėje pasako, kiek naujo', function () {
    config()->set('vientisumas.pastas.vardas', 'alyta.lt');

    $one = ataskaita(nauji: ['a.php'], diff: ['nauji' => ['a.php' => 'naujas']]);
    $two = ataskaita(nauji: ['a.php', 'b.php'], diff: ['nauji' => ['a.php' => 'naujas', 'b.php' => 'naujas']]);

    expect($one->envelope()->subject)->toBe('Vientisumas: 1 naujas radinys – alyta.lt')
        ->and($two->envelope()->subject)->toBe('Vientisumas: 2 nauji radiniai – alyta.lt')
        ->and(ataskaita()->envelope()->subject)->toBe('Vientisumas: viskas švaru – alyta.lt');
});

it('ilgą sąrašą laiške nukerpa', function () {
    $many = array_map(fn (int $i): string => "public/failas-{$i}.php", range(1, 120));

    $mail = ataskaita(nauji: $many);
    $html = $mail->render();

    expect($mail->groups[0]['viso'])->toBe(120)
        ->and($mail->groups[0]['eilutes'])->toHaveCount(50)
        ->and($html)->toContain('ir dar 70');
});

it('perspėja, kai patikra nespėjo', function () {
    $mail = new IntegrityReport([
        'nauji' => ['public/shell.php'],
        'pakeisti' => [],
        'dingę' => [],
        'tikrinta' => 100,
        'trukme' => 60.0,
        'nespejo' => true,
        'pilna' => false,
    ], []);

    expect($mail->render())->toContain('Nespėta apeiti visko');
});

it('užregistruoja patikras tvarkaraštyje', function () {
    config()->set('vientisumas.tvarkarastis.greita', ['07:00', '19:00']);
    config()->set('vientisumas.tvarkarastis.pilna', '03:30');

    $events = app(Schedule::class)->events();

    expect($events)->toHaveCount(3);

    $expressions = array_map(fn ($event): string => $event->expression, $events);

    expect($expressions)->toBe(['0 7 * * *', '0 19 * * *', '30 3 * * *']);
});

it('tvarkaraščio neliečia, kai jis išjungtas', function () {
    config()->set('vientisumas.tvarkarastis.ijungtas', false);

    expect(app(Schedule::class)->events())->toBe([]);
});

it('tvarkaraštį pasuka į nurodytą juostą', function () {
    /*
     | Programos juosta daugelyje projektų palikta UTC, o patikra turi
     | suktis vietiniu laiku – antraip „03:30" serveryje reikštų 05:30.
     */
    config()->set('vientisumas.tvarkarastis.greita', ['07:00']);
    config()->set('vientisumas.tvarkarastis.pilna', null);
    config()->set('vientisumas.tvarkarastis.laiko_juosta', 'Europe/Vilnius');

    $event = app(Schedule::class)->events()[0];

    expect($event->timezone)->toBe('Europe/Vilnius')
        ->and($event->expression)->toBe('0 7 * * *');
});

it('be juostos lieka programos laikas', function () {
    config()->set('vientisumas.tvarkarastis.greita', ['07:00']);
    config()->set('vientisumas.tvarkarastis.pilna', null);

    // Būtent dėl šito nustatymas ir reikalingas: numatytoji Laravel juosta
    // yra `app.timezone`, o ji dažniausiai palikta UTC.
    expect(app(Schedule::class)->events()[0]->timezone)->toBe(config('app.timezone'));
});

it('priima ir cron israiska, ne tik laika', function () {
    config()->set('vientisumas.tvarkarastis.greita', ['0 * * * *']);
    config()->set('vientisumas.tvarkarastis.pilna', '03:30');
    config()->set('vientisumas.tvarkarastis.laiko_juosta', 'Europe/Vilnius');

    $events = app(Schedule::class)->events();

    expect($events[0]->expression)->toBe('0 * * * *')
        ->and($events[0]->timezone)->toBe('Europe/Vilnius')
        // Laikas ir cron israiska gali gyventi salia.
        ->and($events[1]->expression)->toBe('30 3 * * *');
});

it('be proc_open patikra lieka tame paciame procese', function () {
    /*
     | Laravel kiekvieną suplanuotą komandą paleidžia per
     | `Symfony\Component\Process`, o dalis bendro hostingo `proc_open`
     | išjungia. Tyliai nepasileidžia nė viena užduotis, tad ten patikra
     | turi suktis tame pačiame procese kaip `schedule:run`.
     */
    config()->set('vientisumas.tvarkarastis.greita', ['0 * * * *']);
    config()->set('vientisumas.tvarkarastis.pilna', null);
    config()->set('vientisumas.tvarkarastis.atskiras_procesas', false);

    $event = app(Schedule::class)->events()[0];

    expect($event)->toBeInstanceOf(CallbackEvent::class)
        // Laikas ir persidengimo apsauga nedingsta.
        ->and($event->expression)->toBe('0 * * * *');
});

it('su proc_open patikra paleidziama atskirai', function () {
    config()->set('vientisumas.tvarkarastis.greita', ['0 * * * *']);
    config()->set('vientisumas.tvarkarastis.pilna', null);
    config()->set('vientisumas.tvarkarastis.atskiras_procesas', true);

    $event = app(Schedule::class)->events()[0];

    expect($event)->toBeInstanceOf(Event::class)
        ->and($event)->not->toBeInstanceOf(CallbackEvent::class)
        ->and($event->runInBackground)->toBeTrue();
});

it('tame paciame procese patikra tikrai ivyksta', function () {
    /*
     | Svarbiausias iš trijų: tikrina ne tipą, o kad komanda apskritai
     | pasileidžia. `Artisan::call()` vėliavas priima raktais, tad
     | `['--pilna']` pavidalas čia tyliai nieko nepadarytų.
     */
    $s = serveris();

    config()->set('vientisumas.saknys', $s['saknys']);
    config()->set('vientisumas.manifestas', $s['manifestas']);
    config()->set('vientisumas.istorija.katalogas', $s['saknis'].'/istorija');

    file_put_contents($s['manifestas'], app(IntegrityManifest::class)->buildFromProject());

    config()->set('vientisumas.tvarkarastis.greita', ['0 * * * *']);
    config()->set('vientisumas.tvarkarastis.pilna', null);
    config()->set('vientisumas.tvarkarastis.atskiras_procesas', false);

    $event = app(Schedule::class)->events()[0];
    $event->run(app());

    // Patikra palieka pėdsaką istorijoje – vadinasi, ji sukosi.
    expect(app(IntegrityHistory::class)->state())->toHaveKey('tikrinta');
});
