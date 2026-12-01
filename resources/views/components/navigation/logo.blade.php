@use(App\Enums\SeasonalLogo)

@php
    // Farba „oblohy" za motívom; do strán sa stráca v modrej farbe lišty.
    $sky = match ($logo) {
        SeasonalLogo::Plain => null,
        SeasonalLogo::Snowy => '#0ea5e9',
        SeasonalLogo::Snowman => '#38bdf8',
        SeasonalLogo::Advent => '#6d28d9',
        SeasonalLogo::Christmas => '#0f172a',
        SeasonalLogo::Easter => '#d97706',
        SeasonalLogo::Pentecost => '#b91c1c',
        SeasonalLogo::Spring => '#0891b2',
        SeasonalLogo::Summer => '#0284c7',
        SeasonalLogo::Autumn => '#9a3412',
    };

    $flame = fn (float $cx, float $top, float $h, string $fill) => sprintf(
        '<path d="M%1$s %2$s C%3$s %4$s %3$s %5$s %1$s %5$s C%6$s %5$s %6$s %4$s %1$s %2$sZ" fill="%7$s"/>',
        $cx, $top, $cx + $h / 2, $top + $h * .6, $top + $h, $cx - $h / 2, $fill
    );

    $flower = fn (float $cx, float $cy, float $r, string $fill) => collect([[0, -1], [.95, -.31], [.59, .81], [-.59, .81], [-.95, -.31]])
        ->map(fn ($p) => '<circle cx="'.($cx + $p[0] * $r).'" cy="'.($cy + $p[1] * $r).'" r="'.($r * .75).'" fill="'.$fill.'"/>')
        ->implode('')
        .'<circle cx="'.$cx.'" cy="'.$cy.'" r="'.($r * .55).'" fill="#facc15"/>';

    // Rozmiestnenie vločiek, hviezd či lístia: [x, y, polomer].
    $dots = fn (array $points, string $fill) => collect($points)
        ->map(fn ($p) => '<circle cx="'.$p[0].'" cy="'.$p[1].'" r="'.$p[2].'" fill="'.$fill.'"/>')
        ->implode('');
@endphp

<a @class([
        'flex min-w-0 items-center rounded-md font-semibold text-white transition',
        'shrink-0 px-2 py-1 font-serif text-2xl tracking-wide hover:bg-blue-800' => $logo === SeasonalLogo::Plain,
        'hover:brightness-110' => $logo !== SeasonalLogo::Plain,
    ])
    href="{{ url('/') }}" data-logo="{{ $logo->value }}">
    @if ($logo === SeasonalLogo::Plain)
        Hlas Cirkvi
    @else
        {{-- Celé logo je jeden obrázok na výšku lišty; na úzkom displeji sa zmenší. --}}
        <svg viewBox="0 0 232 56" width="232" height="56" class="block h-auto max-w-full"
            role="img" aria-label="Hlas Cirkvi">
            <title>Hlas Cirkvi – {{ $logo->label() }}</title>
            <defs>
                <linearGradient id="logo-fade" x1="0" y1="0" x2="1" y2="0">
                    <stop offset="0" stop-color="{{ $sky }}" stop-opacity="0" />
                    <stop offset=".14" stop-color="{{ $sky }}" />
                    <stop offset=".5" stop-color="{{ $sky }}" stop-opacity=".75" />
                    <stop offset="1" stop-color="{{ $sky }}" stop-opacity="0" />
                </linearGradient>
                <radialGradient id="logo-glow">
                    <stop offset="0" stop-color="#fef08a" stop-opacity=".85" />
                    <stop offset="1" stop-color="#fbbf24" stop-opacity="0" />
                </radialGradient>
            </defs>
            <rect width="232" height="56" fill="url(#logo-fade)" />

            @switch($logo)
                @case(SeasonalLogo::Snowy)
                    {{-- Zasnežený kostolík medzi jedličkami. --}}
                    <path d="M37 26 L54 13 L71 26 V50 H37Z" fill="#e2e8f0" />
                    <path d="M33 28 L54 11 L75 28" stroke="#fff" stroke-width="4.5" fill="none" stroke-linecap="round" stroke-linejoin="round" />
                    <path d="M54 2 V11 M50.5 5.5 H57.5" stroke="#fcd34d" stroke-width="2" />
                    <path d="M49 50 V40 a5 5 0 0 1 10 0 V50Z" fill="#fbbf24" />
                    <circle cx="54" cy="25" r="3.5" fill="#fbbf24" />
                    @foreach ([[20, 1], [90, .85]] as [$cx, $s])
                        <g transform="translate({{ $cx }} 50) scale({{ $s }})">
                            <path d="M0 -44 L9 -29 H-9Z M0 -35 L12 -17 H-12Z M0 -26 L16 -3 H-16Z" fill="#14532d" />
                            <path d="M-7 -30 q3.5 -3 7 0 t7 0 M-10 -18 q3.3 -3 6.7 0 t6.7 0 t6.6 0 M-13 -5 q3.3 -3 6.5 0 t6.5 0 t6.5 0 t6.5 0"
                                stroke="#fff" stroke-width="2.8" fill="none" stroke-linecap="round" />
                        </g>
                    @endforeach
                    <path d="M0 56 Q18 45 42 50 T86 49 T130 52 T190 53 T232 56Z" fill="#fff" />
                    {!! $dots([[8, 14, 1.6], [34, 8, 1.3], [70, 9, 1.8], [82, 24, 1.2], [104, 40, 1.5], [196, 12, 1.8], [212, 32, 1.4], [186, 42, 1.2]], '#fff') !!}
                @break

                @case(SeasonalLogo::Snowman)
                    <circle cx="52" cy="40" r="14" fill="#fff" />
                    <circle cx="52" cy="19" r="10.5" fill="#fff" />
                    <path d="M40 36 L22 26 M28 29.5 L25 23 M64 36 L83 25 M76 29 L82 32" stroke="#78350f" stroke-width="2.2" fill="none" stroke-linecap="round" />
                    <rect x="39" y="9" width="26" height="3.5" rx="1" fill="#0f172a" />
                    <rect x="44" y="0" width="16" height="10" fill="#0f172a" />
                    <rect x="44" y="6" width="16" height="3" fill="#dc2626" />
                    <circle cx="48" cy="17" r="1.7" fill="#0f172a" />
                    <circle cx="56" cy="17" r="1.7" fill="#0f172a" />
                    <path d="M52 20 L66 22.5 L52 24Z" fill="#f97316" />
                    <rect x="41" y="26.5" width="22" height="5.5" rx="2.5" fill="#dc2626" />
                    <rect x="56" y="29" width="5.5" height="14" rx="2" fill="#dc2626" />
                    {!! $dots([[49, 36, 1.7], [49, 43, 1.7], [49, 50, 1.7]], '#0f172a') !!}
                    <path d="M95 18 L105 34 H85Z M95 28 L109 50 H81Z" fill="#14532d" />
                    <path d="M0 56 Q22 47 46 52 T100 50 T160 53 T232 56Z" fill="#fff" />
                    {!! $dots([[12, 12, 1.8], [24, 44, 1.4], [76, 10, 1.8], [104, 8, 1.3], [198, 14, 1.8], [214, 36, 1.4], [188, 44, 1.2]], '#fff') !!}
                @break

                @case(SeasonalLogo::Advent)
                    {{-- Tretia sviečka je ružová (Gaudete) a zapaľuje sa v 3. týždni. --}}
                    @foreach (['#a855f7', '#a855f7', '#f472b6', '#a855f7'] as $i => $color)
                        @php($x = 18 + $i * 21)
                        @if ($i < $candles)
                            <circle cx="{{ $x }}" cy="13" r="15" fill="url(#logo-glow)" />
                        @endif
                        <rect x="{{ $x - 6 }}" y="23" width="12" height="25" rx="2" fill="{{ $color }}" stroke="#fff" stroke-opacity=".45" />
                        <rect x="{{ $x - 3.5 }}" y="25" width="2.5" height="19" rx="1.2" fill="#fff" opacity=".35" />
                        <path d="M{{ $x }} 23 V19" stroke="#fef3c7" stroke-width="1.4" />
                        @if ($i < $candles)
                            {!! $flame($x, 2, 19, '#f97316') !!}
                            {!! $flame($x, 9, 11, '#fde047') !!}
                        @endif
                    @endforeach
                    <ellipse cx="50" cy="47" rx="48" ry="7.5" fill="#166534" />
                    @foreach (range(0, 11) as $i)
                        <ellipse cx="{{ 8 + $i * 7.7 }}" cy="{{ $i % 2 ? 50 : 45 }}" rx="7" ry="3"
                            fill="{{ $i % 3 ? '#16a34a' : '#15803d' }}" transform="rotate({{ $i % 2 ? 22 : -22 }} {{ 8 + $i * 7.7 }} {{ $i % 2 ? 50 : 45 }})" />
                    @endforeach
                    {!! $dots([[16, 49, 2.6], [37, 51, 2.6], [60, 48, 2.6], [82, 50, 2.6]], '#ef4444') !!}
                    {!! $dots([[196, 14, 1.4], [214, 30, 1.1], [188, 44, 1], [206, 48, 1.3]], '#fde68a') !!}
                @break

                @case(SeasonalLogo::Christmas)
                    {{-- Stromček, maštaľ s jasličkami a betlehemská hviezda. --}}
                    <path d="M22 8 L32 23 H12Z M22 17 L36 36 H8Z M22 27 L40 49 H4Z" fill="#15803d" />
                    <rect x="19" y="49" width="6" height="5" fill="#92400e" />
                    {!! $dots([[22, 20, 2], [17, 31, 2], [28, 33, 2], [13, 44, 2], [24, 42, 2], [33, 45, 2]], '#fcd34d') !!}
                    {!! $dots([[25, 26, 1.7], [21, 36, 1.7], [18, 46, 1.7]], '#ef4444') !!}
                    <circle cx="70" cy="40" r="22" fill="url(#logo-glow)" />
                    <path d="M46 35 L70 20 L94 35" stroke="#b45309" stroke-width="5" fill="none" stroke-linecap="round" stroke-linejoin="round" />
                    <path d="M50 34 V53 M90 34 V53" stroke="#b45309" stroke-width="3.5" />
                    <path d="M60 51 L66 43 M80 51 L74 43" stroke="#92400e" stroke-width="2.5" />
                    <path d="M58 43 H82 L78 49 H62Z" fill="#d97706" />
                    <circle cx="65" cy="40" r="3.8" fill="#fde7d0" />
                    <ellipse cx="73" cy="41.5" rx="7" ry="3.2" fill="#fff" />
                    <circle cx="70" cy="9" r="12" fill="url(#logo-glow)" />
                    <path d="M70 0 L72.3 6.7 L82 9 L72.3 11.3 L70 19 L67.7 11.3 L58 9 L67.7 6.7Z" fill="#fef08a" />
                    {!! $dots([[44, 8, 1.2], [96, 14, 1.4], [104, 40, 1], [190, 12, 1.5], [210, 26, 1.1], [198, 44, 1.3], [48, 22, .9]], '#fde68a') !!}
                @break

                @case(SeasonalLogo::Easter)
                    {{-- Kríž vo východe slnka a kraslice. --}}
                    <circle cx="36" cy="30" r="30" fill="url(#logo-glow)" />
                    <path d="M36 28 L36 0 M36 28 L12 6 M36 28 L60 6 M36 28 L4 24 M36 28 L68 24 M36 28 L22 1 M36 28 L50 1"
                        stroke="#fde68a" stroke-width="1.6" opacity=".7" />
                    <path d="M0 56 Q36 31 74 52 Q92 45 112 56Z" fill="#16a34a" />
                    <path d="M36 6 V45 M25 16 H47" stroke="#fff" stroke-width="6" stroke-linecap="round" />
                    <ellipse cx="73" cy="38" rx="10.5" ry="14" fill="#f472b6" />
                    <path d="M63.5 36 l3.8 -3.5 l3.8 3.5 l3.8 -3.5 l3.8 3.5 l3.8 -3.5" stroke="#fff" stroke-width="2" fill="none" />
                    {!! $dots([[68, 44, 1.5], [74, 46, 1.5], [79, 43, 1.5]], '#fff') !!}
                    <ellipse cx="94" cy="43" rx="8.5" ry="11" fill="#38bdf8" />
                    <path d="M86 40 H102 M86.5 46 H101.5" stroke="#fff" stroke-width="2" />
                    {!! $flower(200, 40, 4, '#fff') !!}
                    {!! $flower(214, 20, 3, '#f9a8d4') !!}
                @break

                @case(SeasonalLogo::Pentecost)
                    {{-- Holubica s lúčmi a ohnivé jazyky. --}}
                    <circle cx="52" cy="22" r="28" fill="url(#logo-glow)" />
                    <path d="M52 24 L34 52 M52 24 L52 54 M52 24 L70 52 M52 24 L18 42 M52 24 L86 42" stroke="#fde68a" stroke-width="1.4" opacity=".6" />
                    <path d="M52 15 C44 2 28 0 12 3 C20 8 22 11 20 13 C28 14 30 17 29 20 C37 19 42 22 45 27 L38 36 L52 32 L66 36 L59 27 C62 22 67 19 75 20 C74 17 76 14 84 13 C82 11 84 8 92 3 C76 0 60 2 52 15Z" fill="#fff" />
                    <circle cx="52" cy="14" r="5" fill="#fff" />
                    <path d="M49.5 17 L52 22 L54.5 17Z" fill="#f59e0b" />
                    {!! $dots([[50, 13, .9], [54, 13, .9]], '#1e3a8a') !!}
                    @foreach ([[16, 36], [34, 40], [52, 37], [70, 40], [88, 36]] as [$cx, $top])
                        {!! $flame($cx, $top, 18, '#f97316') !!}
                        {!! $flame($cx, $top + 7, 10, '#fde047') !!}
                    @endforeach
                    {!! $flame(200, 14, 13, '#f97316') !!}
                    {!! $flame(216, 32, 10, '#fbbf24') !!}
                @break

                @case(SeasonalLogo::Spring)
                    {{-- Rozkvitnutá lúka s motýľom. --}}
                    <path d="M0 56 Q26 38 56 47 T112 49 T170 54 T232 56Z" fill="#22c55e" />
                    <path d="M22 52 V24 M48 52 V33 M74 52 V20 M94 52 V39" stroke="#15803d" stroke-width="2.8" />
                    {!! collect([[28, 42, -30], [43, 44, 30], [80, 36, 35]])->map(fn ($l) => '<ellipse cx="'.$l[0].'" cy="'.$l[1].'" rx="7" ry="3" fill="#4ade80" transform="rotate('.$l[2].' '.$l[0].' '.$l[1].')"/>')->implode('') !!}
                    {!! $flower(22, 22, 7, '#f9a8d4') !!}
                    {!! $flower(48, 33, 6, '#fff') !!}
                    {!! $flower(74, 18, 7.5, '#c4b5fd') !!}
                    {!! $flower(94, 39, 5.5, '#fda4af') !!}
                    <g fill="#fbbf24">
                        <ellipse cx="42" cy="9" rx="6.5" ry="5" transform="rotate(25 42 9)" />
                        <ellipse cx="54" cy="9" rx="6.5" ry="5" transform="rotate(-25 54 9)" />
                        <ellipse cx="44" cy="16" rx="4" ry="3" />
                        <ellipse cx="52" cy="16" rx="4" ry="3" />
                    </g>
                    <path d="M48 6 V19" stroke="#78350f" stroke-width="2" stroke-linecap="round" />
                    {!! $flower(200, 42, 4, '#fff') !!}
                    {!! $flower(215, 22, 3, '#f9a8d4') !!}
                @break

                @case(SeasonalLogo::Summer)
                    {{-- Slnko nad kostolíkom v obilnom poli. --}}
                    <circle cx="26" cy="22" r="22" fill="url(#logo-glow)" />
                    <path d="M26 2 V7 M26 37 V42 M6 22 H11 M41 22 H46 M12 8 L15.5 11.5 M36.5 32.5 L40 36 M12 36 L15.5 32.5 M36.5 11.5 L40 8"
                        stroke="#fcd34d" stroke-width="3" stroke-linecap="round" />
                    <circle cx="26" cy="22" r="11" fill="#fbbf24" />
                    <path d="M0 56 Q30 40 70 45 T140 52 T232 56Z" fill="#ca8a04" />
                    <path d="M56 28 H80 V47 H56Z M80 17 H92 V47 H80Z" fill="#fff" />
                    <path d="M53 29 L68 19 L82 29Z M78 18 L86 7 L94 18Z" fill="#dc2626" />
                    <path d="M86 0 V8 M83 3 H89" stroke="#fcd34d" stroke-width="1.8" />
                    <path d="M64 47 V39 a4 4 0 0 1 8 0 V47Z" fill="#78350f" />
                    <circle cx="86" cy="27" r="3" fill="#0369a1" />
                    @foreach ([10, 22, 34, 46, 100] as $x)
                        <path d="M{{ $x }} 56 V43" stroke="#fde047" stroke-width="1.6" />
                        <ellipse cx="{{ $x }}" cy="41" rx="2.6" ry="5.5" fill="#fde047" />
                    @endforeach
                    <path d="M188 20 q5 -5 10 0 q5 -5 10 0 M204 36 q4 -4 8 0 q4 -4 8 0" stroke="#fff" stroke-width="1.8" fill="none" stroke-linecap="round" />
                @break

                @case(SeasonalLogo::Autumn)
                    {{-- Farebný strom, tekvice a padajúce lístie. --}}
                    <path d="M0 56 Q36 43 74 49 T150 52 T232 56Z" fill="#854d0e" />
                    <path d="M36 52 V28 M36 38 L24 26 M36 34 L48 23" stroke="#78350f" stroke-width="5" fill="none" stroke-linecap="round" />
                    <circle cx="22" cy="23" r="13" fill="#ea580c" />
                    <circle cx="50" cy="22" r="13" fill="#dc2626" />
                    <circle cx="36" cy="14" r="14" fill="#f59e0b" />
                    <circle cx="34" cy="28" r="9" fill="#f97316" />
                    <ellipse cx="68" cy="45" rx="8" ry="9" fill="#ea580c" />
                    <ellipse cx="80" cy="45" rx="8" ry="9" fill="#ea580c" />
                    <ellipse cx="74" cy="45" rx="8" ry="10" fill="#fb923c" />
                    <path d="M74 36 q0 -5 5 -6" stroke="#4d7c0f" stroke-width="3" fill="none" stroke-linecap="round" />
                    <ellipse cx="95" cy="49" rx="8" ry="6.5" fill="#f59e0b" />
                    <path d="M95 43 v-4" stroke="#4d7c0f" stroke-width="2.5" stroke-linecap="round" />
                    @foreach ([[78, 12, -35, '#f59e0b'], [94, 25, 30, '#ea580c'], [9, 44, 15, '#fbbf24'], [196, 14, -20, '#f59e0b'], [214, 32, 40, '#ea580c'], [188, 43, 10, '#fbbf24']] as [$x, $y, $angle, $fill])
                        <ellipse cx="{{ $x }}" cy="{{ $y }}" rx="6.5" ry="3.3" fill="{{ $fill }}" transform="rotate({{ $angle }} {{ $x }} {{ $y }})" />
                    @endforeach
                @break
            @endswitch

            {{-- textLength drží nápis rovnako široký v každom písme. --}}
            <g font-family="Georgia, 'Times New Roman', serif" font-weight="700" font-size="24" fill="#fff"
                stroke="#0f172a" stroke-opacity=".55" stroke-width="3" stroke-linejoin="round" paint-order="stroke">
                <text x="114" y="25" textLength="56" lengthAdjust="spacingAndGlyphs">Hlas</text>
                <text x="114" y="48" textLength="76" lengthAdjust="spacingAndGlyphs">Cirkvi</text>
            </g>
        </svg>
    @endif
</a>
