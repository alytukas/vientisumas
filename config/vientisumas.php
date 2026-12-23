<?php

/*
| Failų vientisumo patikra.
|
| Manifestas – kontrolinių sumų sąrašas – surašomas tada, kai projekto
| failai yra teisingi (diegiant arba ranka). Patikra vėliau atsako į
| vieną klausimą: ar serveryje guli TIKSLIAI tie patys failai?
|
| Kodėl to reikia šalia parašų skenerių: skeneris ieško to, ką pažįsta.
| Manifestas neieško nieko – jis tiesiog žino, kad `public/wp-admin.php`
| čia nebuvo. Todėl pagauna ir tokį webshell'ą, kurio niekas dar nematė.
|
| Šį failą galima paskelbti į savo projektą ir laisvai keisti:
|     php artisan vendor:publish --tag=vientisumas-config
*/
return [
    /*
    |---------------------------------------------------------------------
    | Šaknys
    |---------------------------------------------------------------------
    |
    | Katalogai, kuriuos apeina patikra. Raktas tampa kelio pradžia
    | manifeste, tad `'app' => base_path()` duos `app/routes/web.php`.
    |
    | Įprastam Laravel projektui užtenka vienos šaknies. Antros reikia
    | tada, kai viešas katalogas guli KITUR, nei `public_path()` – pvz.
    | bendrame hostinge, kur docroot yra projekto viršuje.
    |
    | Jei viena šaknis guli kitos viduje, vidinė automatiškai nukerpama,
    | kad nebūtų apeita du kartus.
    */
    'saknys' => [
        'app' => base_path(),
    ],

    /*
    |---------------------------------------------------------------------
    | Manifesto failas
    |---------------------------------------------------------------------
    |
    | Turi gulėti ten, kur jo nepasieks naršyklė. `base_path()` tam tinka
    | įprastame Laravel projekte; jei šaknys sukonfigūruotos kitaip,
    | patikrink, ar failas tikrai už docroot ribų.
    |
    | Savęs manifestas neaprašo, tad į „ignoruoti" jo dėti nereikia.
    */
    'manifestas' => base_path('manifest.txt'),

    /*
    |---------------------------------------------------------------------
    | Keliai, kurių manifeste nėra ir neturi būti
    |---------------------------------------------------------------------
    |
    | Tai ne „nesvarbūs" failai – tai failai, kurie atsiranda teisėtai:
    | juos rašo pati programa, serveris, arba jie sąmoningai nekeliami.
    | Be šio sąrašo patikra rėktų po kiekvieno apsilankymo.
    |
    | Lyginama su manifesto raktu (`app/...`) `fnmatch` šablonais.
    |
    | Paskelbus šį failą į projektą, sąrašas PAKEIČIAMAS visas, ne
    | papildomas – tad pasilik tai, kas žemiau, ir rašyk savo apačioje.
    */
    'ignoruoti' => [
        // Programos rašomi dalykai.
        'app/storage/*',
        'app/bootstrap/cache/*',
        'app/.env',
        'app/.env.*',

        // Priklausomybės, kurių diegimo archyve dažnai nebūna.
        'app/node_modules/*',

        // Versijų kontrolė ir vietinis šlamštas.
        'app/.git/*',
        'app/.idea/*',
        'app/.vscode/*',
        'app/*.log',

        // Simbolinė nuoroda į storage arba jos pakaitalas.
        'app/public/storage/*',
    ],

    /*
    |---------------------------------------------------------------------
    | Laiko riba
    |---------------------------------------------------------------------
    |
    | Kiek sekundžių leidžiama sukti patikrą, kol ji nutraukiama.
    | Geriau sąžiningas „nespėjau" nei baltas ekranas po timeout'o.
    |
    | Pilna patikra (su sha256) tą pačią aibę apeina maždaug 12 kartų
    | lėčiau, nes failus reikia perskaityti nuo disko.
    */
    'riba_sekundemis' => 60,

    /*
    |---------------------------------------------------------------------
    | Istorija
    |---------------------------------------------------------------------
    |
    | Patikra pati savaime atminties neturi: ji kaskart sako tą patį, kol
    | failas guli vietoje. Istorija įsimena, KADA radinys pasirodė, ir
    | leidžia siųsti laišką tik dėl to, kas nauja.
    |
    | Laikoma failuose, ne duomenų bazėje: migracijų nereikia, o patikra
    | veikia net tada, kai duomenų bazė neprieinama.
    */
    'istorija' => [
        'katalogas' => storage_path('app/vientisumas'),

        // Kiek žurnalo eilučių laikyti. Senesnės nubyra.
        'ilgis' => 2000,
    ],

    /*
    |---------------------------------------------------------------------
    | Pranešimai paštu
    |---------------------------------------------------------------------
    |
    | Gavėjai – kableliais `VIENTISUMAS_PASTAS` kintamajame, arba tiesiog
    | įrašyti čia. Tuščias sąrašas reiškia, kad laiškai nesiunčiami.
    |
    | Numatytai siunčiama tik tada, kai atsiranda NAUJAS radinys. Antraip
    | tas pats laiškas kartotųsi po kelis kartus per parą, o į tokius
    | greitai nustojama žiūrėti.
    */
    'pastas' => [
        'gavejai' => array_values(array_filter(array_map(
            'trim',
            explode(',', (string) env('VIENTISUMAS_PASTAS', '')),
        ))),

        // Kaip pasivadinti laiške. Numatytai – programos pavadinimas.
        'vardas' => env('VIENTISUMAS_VARDAS'),

        // Siųsti ir tada, kai viskas švaru (gyvybės ženklas).
        'kai_svaru' => false,
    ],

    /*
    |---------------------------------------------------------------------
    | Tvarkaraštis
    |---------------------------------------------------------------------
    |
    | Paketas pats užregistruoja patikras Laravel tvarkaraštyje. Kad jos
    | veiktų, serveryje turi suktis įprastas Laravel cron'as:
    |
    |     * * * * * cd /kelias/i/projekta && php artisan schedule:run
    |
    | Greitoji patikra lygina kelius ir dydžius – kelios sekundės.
    | Pilnoji perskaito kiekvieną failą, tad paleidžiama kartą per parą,
    | naktį.
    */
    'tvarkarastis' => [
        'ijungtas' => true,

        /*
         | Greitoji patikra. Kiekvienas įrašas – arba laikas („07:00"),
         | arba cron išraiška („0 * * * *" – kas valandą). Ji pigi: kelios
         | sekundės ir jokio laiško, kol neatsiranda ko nors naujo, tad
         | dažnumą riboja tik tai, kaip greitai nori sužinoti.
         */
        'greita' => ['07:00', '13:00', '19:00'],

        /*
         | Pilna patikra. `null` – nevykdyti. Ji perskaito kiekvieną failą,
         | tad tinka naktis, o ne kas valanda.
         */
        'pilna' => '03:30',

        /*
         | Kurios juostos laikai aukščiau. `null` reiškia programos juostą
         | (`config('app.timezone')`), o ji daugelyje projektų palikta UTC –
         | tada „03:30" serveryje reikštų 05:30, ir naktinė patikra pataikytų
         | į rytą. Įrašyk savo juostą, pvz. `Europe/Vilnius`; vasaros laikas
         | pasislinks pats.
         */
        'laiko_juosta' => null,

        /*
         | Ar patikrą paleisti atskirame procese. `null` – nuspręsti pagal
         | tai, ar serveryje yra `proc_open`.
         |
         | Laravel kiekvieną suplanuotą komandą paleidžia per
         | `Symfony\Component\Process`, o dalis bendro hostingo `proc_open`
         | išjungia. Tada nepasileidžia nė viena užduotis – ne tik šio
         | paketo – ir pėdsakas lieka vienas: „The Process class relies on
         | proc_open". Tokiu atveju patikra vykdoma tame pačiame procese
         | kaip `schedule:run`.
         |
         | Rašyk `false`, jei `proc_open` yra, bet neveikia kaip reikiant;
         | `true` – jei nori atskiro proceso bet kuriuo atveju.
         */
        'atskiras_procesas' => null,
    ],
];
