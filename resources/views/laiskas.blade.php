{{--
| Vientisumo laiškas.
|
| Grynas HTML be Laravel pašto komponentų: paketas neturi versti projekto
| paskelbti `vendor/mail` temos, o laiškas turi atrodyti vienodai ir ten,
| kur tos temos niekas nelietė.
|
| Stilius įrašytas eilutėse, nes pašto klientai `<style>` bloką dažnai
| išmeta. Tamsaus fono nėra sąmoningai – juodas laiškas Gmail'e telefone
| pasidaro neįskaitomas.
--}}
<!DOCTYPE html>
<html lang="lt">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Vientisumo patikra</title>
</head>
<body style="margin:0;padding:0;background:#f4f4f5;font-family:-apple-system,BlinkMacSystemFont,'Segoe UI',Roboto,Helvetica,Arial,sans-serif;color:#18181b;">
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#f4f4f5;padding:24px 12px;">
    <tr>
        <td align="center">
            <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="max-width:640px;background:#ffffff;border-radius:12px;overflow:hidden;">

                <tr>
                    <td style="padding:24px 24px 8px 24px;border-top:4px solid {{ $clean ? '#16a34a' : ($fresh !== [] ? '#dc2626' : '#d97706') }};">
                        <div style="font-size:13px;color:#71717a;letter-spacing:.04em;text-transform:uppercase;">
                            {{ $appName }}
                        </div>
                        <h1 style="margin:6px 0 0 0;font-size:22px;line-height:1.3;font-weight:700;">
                            @if ($clean)
                                Failai nepaliesti
                            @elseif ($fresh !== [])
                                Atsirado {{ count($fresh) }} {{ count($fresh) === 1 ? 'naujas radinys' : 'nauji radiniai' }}
                            @else
                                Radinių: {{ $total }}
                            @endif
                        </h1>
                    </td>
                </tr>

                <tr>
                    <td style="padding:12px 24px 0 24px;font-size:14px;color:#52525b;line-height:1.6;">
                        Tikrinta {{ number_format($result['tikrinta'], 0, ',', ' ') }} failų per
                        {{ $result['trukme'] }} s
                        ({{ $result['pilna'] ? 'su sha256' : 'keliai ir dydžiai' }}).

                        @if ($result['nespejo'])
                            <div style="margin-top:12px;padding:10px 12px;background:#fef3c7;border-radius:8px;color:#92400e;">
                                Nespėta apeiti visko per skirtą laiką – sąrašas nepilnas.
                            </div>
                        @endif
                    </td>
                </tr>

                @if ($clean)
                    <tr>
                        <td style="padding:16px 24px 28px 24px;font-size:14px;color:#15803d;">
                            Viskas atitinka manifestą.
                        </td>
                    </tr>
                @else
                    @if ($fresh !== [])
                        <tr>
                            <td style="padding:20px 24px 0 24px;">
                                <div style="font-size:15px;font-weight:700;color:#dc2626;margin-bottom:6px;">
                                    Nauja nuo praeitos patikros
                                </div>
                                <div style="font-size:13px;color:#71717a;margin-bottom:10px;">
                                    Būtent dėl šito atėjo šis laiškas.
                                </div>
                                <table role="presentation" width="100%" cellpadding="0" cellspacing="0"
                                       style="font-family:ui-monospace,SFMono-Regular,Menlo,Consolas,monospace;font-size:12px;">
                                    @foreach ($fresh as $row)
                                        <tr>
                                            <td style="padding:5px 8px;background:#fef2f2;border-radius:6px;word-break:break-all;">
                                                <span style="color:#dc2626;">{{ $row['tipas'] }}</span>
                                                <span style="color:#18181b;">{{ $row['kelias'] }}</span>
                                            </td>
                                        </tr>
                                        <tr><td style="height:3px;line-height:3px;">&nbsp;</td></tr>
                                    @endforeach
                                </table>
                            </td>
                        </tr>
                    @endif

                    @foreach ($groups as $group)
                        <tr>
                            <td style="padding:20px 24px 0 24px;">
                                <div style="font-size:15px;font-weight:700;margin-bottom:10px;">
                                    {{ $group['antraste'] }}
                                    <span style="color:#71717a;font-weight:400;">({{ $group['viso'] }})</span>
                                </div>
                                <table role="presentation" width="100%" cellpadding="0" cellspacing="0"
                                       style="font-family:ui-monospace,SFMono-Regular,Menlo,Consolas,monospace;font-size:12px;">
                                    @foreach ($group['eilutes'] as $row)
                                        <tr>
                                            <td style="padding:5px 8px;background:#fafafa;border-radius:6px;word-break:break-all;">
                                                {{ $row['kelias'] }}
                                                @if ($row['nuo'] !== '')
                                                    <span style="color:#a1a1aa;"> · nuo {{ $row['nuo'] }}</span>
                                                @endif
                                            </td>
                                        </tr>
                                        <tr><td style="height:3px;line-height:3px;">&nbsp;</td></tr>
                                    @endforeach
                                </table>
                                @if ($group['daugiau'] > 0)
                                    <div style="font-size:12px;color:#71717a;margin-top:6px;">
                                        ...ir dar {{ $group['daugiau'] }}
                                    </div>
                                @endif
                            </td>
                        </tr>
                    @endforeach

                    <tr>
                        <td style="padding:24px;">
                            <div style="padding:14px 16px;background:#fafafa;border-radius:8px;font-size:13px;color:#52525b;line-height:1.6;">
                                <code style="font-family:ui-monospace,monospace;">php artisan vientisumas:istorija</code>
                                – kada kiekvienas radinys pasirodė.<br>
                                <code style="font-family:ui-monospace,monospace;">php artisan vientisumas:manifestas</code>
                                – įteisina dabartinę būklę; tik įsitikinus, kad failai tikrai savi.
                            </div>
                        </td>
                    </tr>
                @endif

                <tr>
                    <td style="padding:0 24px 24px 24px;font-size:11px;color:#a1a1aa;line-height:1.6;">
                        Manifestas yra liudijimas, o ne apsauga: jis parodo, kad failai pasikeitė,
                        bet sustabdyti to negali.
                    </td>
                </tr>

            </table>
        </td>
    </tr>
</table>
</body>
</html>
