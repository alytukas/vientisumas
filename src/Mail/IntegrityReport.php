<?php

namespace Alyta\Vientisumas\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/*
| Laiškas apie vientisumo radinius.
|
| Rašomas taip, kad būtų suprantamas telefone, pusiau pabudus: antraštėje
| – kiek ir ko, kūne – patys keliai su pirmo pastebėjimo laiku.
|
| Naujieji radiniai eina viršuje ir atskirai nuo senųjų: jei failas guli
| nuo praeitos savaitės, tai jau matei, o jei atsirado prieš valandą –
| būtent dėl to laiškas ir atėjo.
|
| Visa, ką mato šablonas, suskaičiuojama čia: Blade'e `$this` nėra pats
| laiškas, tad metodų iš ten pasiekti negalima – tik viešas savybes.
*/
class IntegrityReport extends Mailable
{
    use Queueable, SerializesModels;

    /** Kiek kelių rodoma vienoje grupėje – toliau laiškas tampa siena. */
    private const SHOW = 50;

    /** @var list<array{tipas: string, kelias: string}> */
    public array $fresh = [];

    /** @var list<array{antraste: string, eilutes: list<array{kelias: string, nuo: string}>, viso: int, daugiau: int}> */
    public array $groups = [];

    public int $total;

    public bool $clean;

    public string $appName;

    public function __construct(public array $result, array $diff)
    {
        $since = $diff['visi'] ?? [];

        foreach ($diff['nauji'] ?? [] as $path => $type) {
            $this->fresh[] = ['tipas' => $type, 'kelias' => $path];
        }

        $this->fresh = array_slice($this->fresh, 0, self::SHOW);

        foreach (['nauji' => 'Nauji failai', 'pakeisti' => 'Pakeisti failai', 'dingę' => 'Dingę failai'] as $key => $label) {
            $items = $result[$key] ?? [];

            if ($items === []) {
                continue;
            }

            $rows = [];

            foreach (array_slice($items, 0, self::SHOW) as $path) {
                $rows[] = ['kelias' => $path, 'nuo' => $this->seenAt($since[$path]['nuo'] ?? null)];
            }

            $this->groups[] = [
                'antraste' => $label,
                'eilutes' => $rows,
                'viso' => count($items),
                'daugiau' => max(0, count($items) - self::SHOW),
            ];
        }

        $this->total = count($result['nauji'] ?? [])
            + count($result['pakeisti'] ?? [])
            + count($result['dingę'] ?? []);

        $this->clean = $this->total === 0;

        $this->appName = (string) (config('vientisumas.pastas.vardas')
            ?: config('app.name', 'Laravel'));
    }

    public function envelope(): Envelope
    {
        $fresh = count($this->fresh);

        $subject = match (true) {
            $fresh > 0 => sprintf(
                'Vientisumas: %d %s – %s',
                $fresh,
                $fresh === 1 ? 'naujas radinys' : 'nauji radiniai',
                $this->appName,
            ),
            $this->clean => "Vientisumas: viskas švaru – {$this->appName}",
            default => sprintf(
                'Vientisumas: %d %s – %s',
                $this->total,
                $this->total === 1 ? 'radinys' : 'radiniai',
                $this->appName,
            ),
        };

        return new Envelope(subject: $subject);
    }

    public function content(): Content
    {
        return new Content(view: 'vientisumas::laiskas');
    }

    private function seenAt(?string $iso): string
    {
        $time = $iso === null ? false : strtotime($iso);

        return $time === false ? '' : date('Y-m-d H:i', $time);
    }
}
