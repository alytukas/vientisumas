# Vientisumas

Failų vientisumo manifestas Laravel projektams.

Surašo kontrolinių sumų sąrašą tada, kai failai teisingi, o paskui periodiškai
klausia: ar serveryje guli **tiksliai** tie patys failai? Radęs ką nors naujo –
parašo laišką.

## Kam to reikia šalia antivirusų

Parašų skeneris ieško to, ką pažįsta. Manifestas neieško nieko – jis tiesiog
žino, kad `public/wp-admin.php` čia nebuvo. Todėl pagauna ir tokį webshell'ą,
kurio niekas dar nematė.

Ko jis **nepadaro**: tai liudijimas, o ne apsauga. Užpuolikas, galintis rašyti
failus, gali perrašyti ir manifestą. Realiai dauguma užkrėtimų yra automatiniai
ir to netikrina, bet pažadėti daugiau būtų melas. Todėl manifestas turi gulėti
ten, kur jo nepasiekia naršyklė.

## Diegimas

Paketo Packagist'e nėra, tad pirma nurodomas repozitoriumas:

```bash
composer config repositories.vientisumas vcs https://github.com/alytukas/vientisumas
composer require alyta/vientisumas
```

Tas pats rankomis – į projekto `composer.json`:

```json
"repositories": [
    { "type": "vcs", "url": "https://github.com/alytukas/vientisumas" }
]
```

Konfigūracija pasiimama tik tada, kai nori ją keisti:

```bash
php artisan vendor:publish --tag=vientisumas-config
```

## Kaip naudoti

### 1. Surašyk manifestą

Kai esi tikras, kad failai teisingi:

```bash
php artisan vientisumas:manifestas
```

Projektams su CI – iš paruošto diegimo katalogo, prieš suspaudžiant archyvą.
Taip manifestas keliauja kartu su failais, kuriuos aprašo, ir serveryje jo
niekas neperrašo:

```bash
php artisan vientisumas:manifestas release
```

Antruoju atveju katalogo pakatalogiai turi vadintis taip pat, kaip `saknys`
raktai: `release/app/...` tampa `app/...`.

### 2. Tikrink

```bash
php artisan vientisumas:tikrinti            # keliai ir dydžiai, sekundės
php artisan vientisumas:tikrinti --pilna    # dar ir sha256, apie 12× lėčiau
php artisan vientisumas:tikrinti --laiskas  # parašyti, jei yra ko
```

Grąžina `1`, jei radinių yra – tinka ir CI.

### 3. Žiūrėk istoriją

```bash
php artisan vientisumas:istorija
```

```
Paskutinė patikra: 2026-12-20 18:34

Radiniai: 1
+--------+------------------+------------------+
| Kas    | Nuo              | Kelias           |
+--------+------------------+------------------+
| naujas | 2026-12-14 03:30 | public/shell.php |
+--------+------------------+------------------+

Žurnalas:
  2026-12-14 03:30  atsirado    public/shell.php
  2026-12-01 11:02  manifestas  – surašytas iš naujo
```

Stulpelis „Nuo" atsako į klausimą, kurio viena patikra atsakyti negali: ar
failas atsirado šiandien, ar guli nuo tada, kai niekas nežiūrėjo.

## Cron

Paketas pats užregistruoja patikras Laravel tvarkaraštyje. Serveryje tereikia
įprasto Laravel cron'o:

```
* * * * * cd /kelias/i/projekta && php artisan schedule:run >> /dev/null 2>&1
```

Kada paleisti, nurodoma dviem būdais: „07:00" yra laikas, o „0 * * * *" –
cron išraiška. Greitoji patikra pigi (kelios sekundės, ir jokio laiško, kol
nieko naujo), tad kas valanda jai visai tinka:

```php
'greita' => ['0 * * * *'],
'pilna'  => '03:30',
```

Numatytai: greitoji patikra 07:00, 13:00 ir 19:00, pilnoji – 03:30. Laikai
skaičiuojami `tvarkarastis.laiko_juosta` juosta; jos nenurodžius imama
`config('app.timezone')`, o ji daugelyje projektų palikta UTC – tada „03:30"
serveryje reikštų ne 03:30.

### Jei bendras hostingas išjungęs `proc_open`

Laravel kiekvieną suplanuotą komandą paleidžia atskirame procese, per
`Symfony\Component\Process`. Dalis bendro hostingo (tarp jų Hostinger)
`proc_open` išjungia, ir tada **nepasileidžia nė viena** suplanuota
užduotis – ne tik šio paketo. Pėdsakas lieka vienas, logų eilutė:

```
production.ERROR: The Process class relies on proc_open, which is not
available on your PHP installation.
```

Paketas tai aptinka pats ir tokiu atveju vykdo patikrą tame pačiame
procese kaip `schedule:run`. Jei reikia nuspręsti rankomis:

```php
'atskiras_procesas' => false,  // null – aptikti, true – visada atskirai
```

Verta pasitikrinti ir kitas projekto užduotis: jei jos registruotos per
`Schedule::command()`, serveryje su išjungtu `proc_open` jos tyliai
nesisuka.

Jei projekte Laravel cron'o nėra, galima kabinti komandą tiesiai:

```
0 7,13,19 * * * cd /kelias/i/projekta && php artisan vientisumas:tikrinti --laiskas
```

## Laiškai

```
VIENTISUMAS_PASTAS=as@pavyzdys.lt,kitas@pavyzdys.lt
VIENTISUMAS_VARDAS=pavyzdys.lt
```

Laiškas siunčiamas **tik dėl to, kas nauja**. Kol tas pats failas guli vietoje,
kartoti nėra prasmės: į kasdien pasikartojantį laišką nustojama žiūrėti maždaug
per savaitę. Tam ir yra istorija.

Norint gyvybės ženklo ir tada, kai švaru – `pastas.kai_svaru => true`.

## Konfigūracija

Įdomiausia dalis – `saknys`. Įprastam projektui užtenka vienos:

```php
'saknys' => [
    'app' => base_path(),
],
```

Antros prireikia, kai viešas katalogas guli kitur, nei `public_path()` – pvz.
bendrame hostinge, kur docroot yra projekto viršuje:

```php
'saknys' => [
    'app' => base_path(),
    'public' => realpath(base_path('..')),
],
```

Jei viena šaknis guli kitos viduje, vidinė automatiškai nukerpama – antraip ji
būtų apeita du kartus ir visas medis pasirodytų kaip nauji failai.

Likę nustatymai paaiškinti pačiame `config/vientisumas.php`.

## Kodėl dvi patikros, o ne viena

Išmatuota su 10 710 failų (85 MB):

| Būdas | Trukmė |
|---|---|
| Keliai ir dydžiai | 12,9 s |
| Dar ir sha256 | 160,3 s |

Skirtumas yra **12×**, ir jis kyla ne iš maišos skaičiavimo, o iš failų
skaitymo. Dydis gaunamas veltui – katalogo apėjimas jį jau turi, o prirašytas
kodas failą pailgina. Todėl greitoji patikra sukasi kelis kartus per parą, o
pilnoji – kartą naktį.

## Testai

```bash
composer install
composer test
```

## Licencija

MIT.
