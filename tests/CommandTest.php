<?php

use Alyta\Vientisumas\Mail\IntegrityReport;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Mail;

/*
| Komandų testai.
|
| Čia tikrinama tai, ką iš tikrųjų paleidžia cron'as: ar patikra grąžina
| teisingą išėjimo kodą ir ar laiškas iškeliauja tik tada, kai yra ko
| pranešti. Antraip kasdienis laiškas pavirstų fonu, kurio niekas neatidaro.
*/

/** Pastato „serverį" ir nukreipia į jį konfigūraciją – taip, kaip matys komanda. */
function paruostas(array $files = []): array
{
    $server = serveris($files);

    config()->set('vientisumas.saknys', $server['saknys']);
    config()->set('vientisumas.manifestas', $server['manifestas']);
    config()->set('vientisumas.istorija.katalogas', $server['saknis'].'/istorija');
    config()->set('vientisumas.pastas.gavejai', ['admin@example.test']);

    return $server;
}

it('nekrenta, kai manifesto dar nėra', function () {
    paruostas();

    $this->artisan('vientisumas:tikrinti')
        ->expectsOutputToContain('Manifesto nėra')
        ->assertExitCode(0);
});

it('surašo manifestą iš gyvo projekto', function () {
    $server = paruostas();

    $this->artisan('vientisumas:manifestas', ['--no-interaction' => true])
        ->assertExitCode(0);

    expect(is_file($server['manifestas']))->toBeTrue()
        ->and(file_get_contents($server['manifestas']))->toContain('app/routes/web.php');
});

it('grąžina nulį, kai viskas atitinka manifestą', function () {
    paruostas();

    $this->artisan('vientisumas:manifestas', ['--no-interaction' => true]);

    $this->artisan('vientisumas:tikrinti')
        ->expectsOutputToContain('Viskas atitinka manifestą')
        ->assertExitCode(0);
});

it('grąžina vienetą, kai randa svetimą failą', function () {
    $server = paruostas();
    $this->artisan('vientisumas:manifestas', ['--no-interaction' => true]);

    file_put_contents($server['saknis'].'/public/shell.php', '<?php eval($_POST[0]);');

    $this->artisan('vientisumas:tikrinti')
        ->expectsOutputToContain('public/shell.php')
        ->assertExitCode(1);
});

it('siunčia laišką dėl naujo radinio', function () {
    Mail::fake();

    $server = paruostas();
    $this->artisan('vientisumas:manifestas', ['--no-interaction' => true]);
    file_put_contents($server['saknis'].'/public/shell.php', '<?php');

    $this->artisan('vientisumas:tikrinti', ['--laiskas' => true])->assertExitCode(1);

    Mail::assertSent(IntegrityReport::class, function (IntegrityReport $mail): bool {
        return $mail->hasTo('admin@example.test')
            && $mail->fresh[0]['kelias'] === 'public/shell.php';
    });
});

it('to paties radinio antrą kartą nebepraneša', function () {
    Mail::fake();

    $server = paruostas();
    $this->artisan('vientisumas:manifestas', ['--no-interaction' => true]);
    file_put_contents($server['saknis'].'/public/shell.php', '<?php');

    $this->artisan('vientisumas:tikrinti', ['--laiskas' => true]);
    $this->artisan('vientisumas:tikrinti', ['--laiskas' => true])
        ->expectsOutputToContain('Nieko naujo');

    Mail::assertSentCount(1);
});

it('su --visada praneša ir tada, kai nieko naujo', function () {
    Mail::fake();

    $server = paruostas();
    $this->artisan('vientisumas:manifestas', ['--no-interaction' => true]);
    file_put_contents($server['saknis'].'/public/shell.php', '<?php');

    $this->artisan('vientisumas:tikrinti', ['--laiskas' => true]);
    $this->artisan('vientisumas:tikrinti', ['--laiskas' => true, '--visada' => true]);

    Mail::assertSentCount(2);
});

it('švarios patikros nepraneša, nebent paprašyta', function () {
    Mail::fake();

    paruostas();
    $this->artisan('vientisumas:manifestas', ['--no-interaction' => true]);

    $this->artisan('vientisumas:tikrinti', ['--laiskas' => true]);
    Mail::assertNothingSent();

    config()->set('vientisumas.pastas.kai_svaru', true);
    $this->artisan('vientisumas:tikrinti', ['--laiskas' => true]);

    Mail::assertSent(IntegrityReport::class, fn (IntegrityReport $mail): bool => $mail->clean);
});

it('be gavėjų laiško nesiunčia ir dėl to nekrenta', function () {
    Mail::fake();

    $server = paruostas();
    config()->set('vientisumas.pastas.gavejai', []);

    $this->artisan('vientisumas:manifestas', ['--no-interaction' => true]);
    file_put_contents($server['saknis'].'/public/shell.php', '<?php');

    $this->artisan('vientisumas:tikrinti', ['--laiskas' => true])
        ->expectsOutputToContain('Gavėjų nėra')
        ->assertExitCode(1);

    Mail::assertNothingSent();
});

it('rodo istoriją su pirmo pastebėjimo laiku', function () {
    $server = paruostas();
    Artisan::call('vientisumas:manifestas', ['--no-interaction' => true]);
    file_put_contents($server['saknis'].'/public/shell.php', '<?php');
    Artisan::call('vientisumas:tikrinti');

    expect(Artisan::call('vientisumas:istorija'))->toBe(0);

    $output = Artisan::output();

    expect($output)->toContain('public/shell.php')
        ->toContain('naujas')
        ->toContain('atsirado')
        ->toContain(date('Y-m-d'));
});

it('surašius manifestą iš naujo, radiniai iš istorijos dingsta', function () {
    $server = paruostas();
    $this->artisan('vientisumas:manifestas', ['--no-interaction' => true]);
    file_put_contents($server['saknis'].'/public/shell.php', '<?php');
    $this->artisan('vientisumas:tikrinti');

    // Įteisiname dabartinę būklę – radinys tampa teisėtu failu.
    $this->artisan('vientisumas:manifestas', ['--no-interaction' => true]);

    $this->artisan('vientisumas:tikrinti')
        ->expectsOutputToContain('Viskas atitinka manifestą')
        ->assertExitCode(0);
});
