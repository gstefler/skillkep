@php
    /**
     * Fixed A4 landscape layout for dompdf: a full-page SVG background with
     * absolutely positioned text on top, everything in mm. The colours are the
     * design system's brand and gold scales; dompdf has no CSS variables.
     *
     * @var \App\Services\Certificates\Certificate $certificate
     * @var array{size: int, lineHeight: float, lines: list<string>} $learner
     * @var array{size: int, lineHeight: float, lines: list<string>} $course
     * @var array{size: int, lineHeight: float, lines: list<string>} $distributor
     */
    $background = 'data:image/svg+xml;base64,'.base64_encode(view('exports.certificate-background')->render());
    $mm = fn (float $points): float => $points * 25.4 / 72;
    // The learner's name sits in the middle of its 22 mm band.
    $learnerTop = 72 + (22 - $mm($learner['lineHeight'] * count($learner['lines']))) / 2;
@endphp
<!DOCTYPE html>
<html lang="hu">
<head>
    <meta charset="utf-8">
    <title>Tanúsítvány – {{ $certificate->learner }} – {{ $certificate->course }}</title>
    <style>
        @page { margin: 0; }
        body { margin: 0; font-family: Plex, PlexExt, 'DejaVu Sans'; color: #ffffff; }
        div { position: absolute; white-space: nowrap; line-height: 1; }
        .lead { left: 26mm; font-size: 12pt; color: #cfeaee; }
        .label { top: 147mm; font-size: 8.5pt; color: #a2d6dd; }
        .value { top: 153mm; font-size: 14pt; font-weight: bold; }
    </style>
</head>
<body>
    <img src="{{ $background }}" alt="" style="position: absolute; left: 0; top: 0; width: 297mm; height: 210mm">

    <div style="left: 42mm; top: 23.4mm; font-size: 13pt; font-weight: bold">Skill K.E.P</div>
    <div style="left: 26mm; top: 41mm; font-size: 40pt; letter-spacing: 7pt; color: #eebd57">TANÚSÍTVÁNY</div>

    <div class="lead" style="top: 65mm">Ezúton igazoljuk, hogy</div>
    @foreach ($learner['lines'] as $line)
        <div style="left: 26mm; top: {{ $learnerTop + $mm($learner['lineHeight']) * $loop->index }}mm; font-size: {{ $learner['size'] }}pt; font-weight: bold">{{ $line }}</div>
    @endforeach

    <div class="lead" style="top: 97mm">az alábbi online képzés követelményeit sikeresen teljesítette:</div>
    @foreach ($course['lines'] as $line)
        <div style="left: 26mm; top: {{ 107 + $mm($course['lineHeight']) * $loop->index }}mm; font-size: {{ $course['size'] }}pt; color: #eebd57">{{ $line }}</div>
    @endforeach

    <div class="label" style="left: 80mm">A képzés elvégzésének dátuma</div>
    <div class="value" style="left: 80mm">{{ $certificate->completedAt->format('Y. m. d.') }}</div>

    <div class="label" style="left: 146mm">A záróvizsga eredménye</div>
    <div class="value" style="left: 146mm">{{ $certificate->score }} %</div>

    <div class="label" style="left: 196mm">A képzés forgalmazója</div>
    @foreach ($distributor['lines'] as $line)
        <div class="value" style="left: 196mm; top: {{ 153 + $mm($distributor['lineHeight']) * $loop->index }}mm; font-size: {{ $distributor['size'] }}pt">{{ $line }}</div>
    @endforeach

    <div style="left: 26mm; top: 186mm; font-size: 7.5pt; color: #a2d6dd">A tanúsítvány a megnevezett online képzés sikeres teljesítését igazolja. Nem tanúsít államilag elismert szakképesítést.</div>
</body>
</html>
