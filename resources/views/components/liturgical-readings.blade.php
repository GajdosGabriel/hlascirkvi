<x-cards.card :title="'Liturgia dňa'" :icon="'components.icons.book'">
    {{-- Dáta: App\Services\Liturgy\DailyReadings. Farba sa kreslí inline —
         Tailwind triedy poskladané v PHP by do CSS nevygeneroval. --}}
    @php
        $color   = $day->color();
        $section = $day->mainSection();
    @endphp

    <div class="h-1.5" style="background: {{ $color->hex() }}" title="Liturgická farba: {{ $color->label() }}"></div>

    <div class="card_body py-3">
        <p class="text-xs uppercase tracking-wide text-gray-500">
            {{ $day->calendar->date->translatedFormat('l, j. F Y') }}
        </p>

        <h3 class="mt-1 flex items-start gap-2 text-lg font-bold leading-snug text-gray-800">
            <span class="mt-2 inline-block h-2.5 w-2.5 shrink-0 rounded-full ring-1 ring-black/10"
                  style="background: {{ $color->hex() }}" aria-hidden="true"></span>
            <span>{{ $day->title() }}</span>
        </h3>

        @if ($day->subtitle())
            <p class="text-sm text-gray-600">{{ $day->subtitle() }}</p>
        @endif

        @if ($day->obligation())
            <p class="mt-1 inline-block rounded-full bg-amber-100 px-2 py-0.5 text-xs font-semibold text-amber-800">
                Prikázaný sviatok
            </p>
        @endif

        {{-- Pod lg (jeden stĺpec) je karta zbalená, inak by odsunula výpis
             pod okraj displeja. Prepína sa zaškrtávacím políčkom, bez
             JavaScriptu; na desktope je obsah vidno vždy. --}}
        <input type="checkbox" id="liturgy-toggle" class="peer sr-only lg:hidden">
        <label for="liturgy-toggle"
               class="mt-2 flex cursor-pointer select-none items-center gap-1 py-1 text-sm font-semibold text-gray-800 peer-checked:[&>.liturgy-closed]:hidden peer-checked:[&>.liturgy-open]:inline peer-checked:[&>i]:rotate-180 peer-focus-visible:outline-2 peer-focus-visible:outline-blue-600 lg:hidden">
            <span class="liturgy-closed">Zobraziť čítania</span>
            <span class="liturgy-open hidden">Skryť čítania</span>
            <i class="ph ph-caret-down text-gray-500" aria-hidden="true"></i>
        </label>

        <div class="hidden peer-checked:block lg:block">
        <p class="mt-1 text-xs text-gray-500">{{ implode(' · ', $day->calendar->contextParts()) }}</p>

        @if ($section)
            <ul class="mt-3 space-y-2 text-sm">
                @foreach ($section['lines'] as $line)
                    @continue($line['type'] === 'sequence')

                    <li class="{{ $line['type'] === 'gospel' ? '-mx-2 rounded-sm bg-gray-50 p-2' : '' }}">
                        <span class="block text-xs font-semibold uppercase text-gray-500">{{ $line['label'] }}</span>

                        {{-- Klik na citáciu rozbalí text (details, bez JavaScriptu).
                             Keď text nemáme, citácia vedie na stránku čítaní. --}}
                        @foreach ($line['options'] as $option)
                            @unless ($loop->first)
                                <span class="block text-xs text-gray-500">{{ $option['label'] ?: 'alebo' }}</span>
                            @endunless

                            @if (! empty($option['text']))
                                <details class="group">
                                    <summary class="cursor-pointer font-semibold text-gray-800 hover:underline">
                                        {{ $option['citation'] }}
                                        <i class="ph ph-caret-down text-gray-500 group-open:rotate-180" aria-hidden="true"></i>
                                    </summary>

                                    @if ($option['heading'])
                                        <p class="mt-1 italic text-gray-700">„{{ $option['heading'] }}“</p>
                                    @endif

                                    <div class="mt-1 max-h-96 overflow-y-auto whitespace-pre-line leading-relaxed text-gray-700">{{ $option['text'] }}</div>
                                </details>
                            @else
                                <a href="{{ route('readings.show') }}#{{ $option['anchor'] }}" class="font-semibold text-gray-800">
                                    {{ $option['citation'] }}
                                </a>
                            @endif
                        @endforeach

                        @if ($line['type'] === 'gospel' && ! empty($line['options'][0]['heading']) && empty($line['options'][0]['text']))
                            <span class="block italic text-gray-700">„{{ $line['options'][0]['heading'] }}“</span>
                        @endif

                        @if ($line['type'] === 'psalm' && $line['response'])
                            <span class="block text-gray-600">R.: {{ $line['response'] }}</span>
                        @endif
                    </li>
                @endforeach
            </ul>
        @elseif (! $day->record)
            <p class="mt-3 text-sm text-gray-600">Citácie čítaní sa teraz nepodarilo načítať.</p>
        @endif

        <p class="mt-3 flex flex-wrap items-center justify-between gap-x-3 gap-y-1 text-sm">
            <a href="{{ route('readings.show') }}" class="font-semibold">
                Čítania na celý týždeň <i class="ph ph-caret-double-right" aria-hidden="true"></i>
            </a>
            <a href="{{ $day->sourceUrl }}" target="_blank" rel="noopener" class="text-gray-500 hover:underline">
                Plné znenie (KBS)
            </a>
        </p>

        @if ($homilies->isNotEmpty())
            <div class="mt-3 border-t border-gray-100 pt-2">
                <p class="text-xs font-semibold uppercase text-gray-500">Toto evanjelium v archíve</p>

                <ul class="mt-1 space-y-1 text-sm">
                    @foreach ($homilies as $homily)
                        <li>
                            <a href="{{ route('post.show', [$homily['id'], $homily['slug']]) }}" class="block truncate">
                                {{ $homily['title'] }}
                            </a>
                            <span class="text-xs text-gray-500">
                                {{ $homily['canal'] }} · pred {{ $homily['years_ago'] }} rokmi
                            </span>
                        </li>
                    @endforeach
                </ul>
            </div>
        @endif

        <p class="mt-3 border-t border-gray-100 pt-2 text-xs text-gray-500">
            @if ($milestone['days'] === 1)
                Zajtra: <strong>{{ $milestone['title'] }}</strong>
            @else
                Do {{ $milestone['until'] }} ešte <strong>{{ $milestone['days_label'] }}</strong>
            @endif
        </p>
        </div>
    </div>
</x-cards.card>
