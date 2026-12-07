@extends('layouts.app')

@section('body-class', 'ar-body')

@php
    $seo = [
        'title' => 'Kresťanské osobnosti a spoločenstvá',
        'description' => 'Kazatelia, kňazi, cirkvi a kresťanské spoločenstvá, ktorých kázne a videá '
            . 'nájdete na Hlase cirkvi. Pri každom je počet zverejnených príspevkov.',
        'canonical' => route('frontlist.index'),
    ];

    // Výsledky hľadania do vyhľadávačov nepatria.
    if ($search !== '') {
        $seo['robots'] = 'noindex, follow';
    }
@endphp

@section('content')
    <div class="mx-auto max-w-6xl px-4 py-8">
        <header class="mb-6">
            <h1 class="text-2xl font-bold">Kresťanské osobnosti a spoločenstvá</h1>
            <p class="mt-1 text-gray-600">
                Kazatelia, kňazi, cirkvi a spoločenstvá, ktorých príspevky sledujeme. Číslo pri mene
                hovorí, koľko ich na webe už je.
            </p>
        </header>

        {{-- Rovnaké pole ako na titulke; filtruje už počas písania (skript dole).
             Bez JavaScriptu sa odošle ako obyčajný formulár. --}}
        <div class="mb-6 flex">
            <form action="{{ route('frontlist.index') }}" method="GET" role="search" data-canal-search
                  class="ar-search {{ $search !== '' ? 'ar-search--open' : '' }} ml-auto">
                <label for="canal-search" class="sr-only">Hľadať kanál</label>
                <input id="canal-search" type="search" name="search" value="{{ $search }}" maxlength="100"
                       placeholder="Hľadať…" autocomplete="off">
                <button type="submit" title="Hľadať" aria-label="Hľadať kanál"><i class="ph ph-magnifying-glass" aria-hidden="true"></i></button>
            </form>
        </div>

        <div data-canal-results aria-live="polite">
        @if ($search !== '')
            <p class="mb-6 text-sm text-gray-500">
                Výsledky pre „{{ $search }}“.
                <a href="{{ route('frontlist.index') }}" class="underline">Zobraziť celý zoznam</a>
            </p>
        @endif

        @forelse ($groups as $group)
            <section id="{{ $group['type']->anchor() }}" class="mb-10 scroll-mt-24">
                <h2 class="mb-3 text-xl font-semibold">{{ $group['type']->cardTitle() }}</h2>

                <ul class="grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-3">
                    @foreach ($group['canals'] as $canal)
                        <li>
                            <a href="{{ route('organizations.show', [$canal->id]) }}"
                               class="flex h-full items-center gap-3 rounded-lg border border-gray-200 bg-white p-3 hover:border-gray-400">

                                {{-- Iniciály ležia pod obrázkom, nie vedľa neho: kanál si
                                     avatar nesie len ako meno súboru a ten na disku
                                     chýbať môže (onerror obrázok odstráni). --}}
                                <span class="relative flex h-11 w-11 shrink-0 items-center justify-center overflow-hidden rounded-full bg-gray-100 font-semibold text-gray-500">
                                    {{ $canal->initials() }}

                                    @if ($canal->avatarUrl())
                                        <img src="{{ $canal->avatarUrl() }}" alt="" width="44" height="44" loading="lazy" data-img-hide
                                             class="absolute inset-0 h-full w-full object-cover">
                                    @endif
                                </span>

                                <span class="min-w-0 flex-1">
                                    <span class="block truncate font-semibold">{{ $canal->title }}</span>
                                    <span class="block text-sm text-gray-500">
                                        {{ $canal->postsCount }} {{ trans_choice('príspevok|príspevky|príspevkov', $canal->postsCount) }}
                                    </span>
                                </span>
                            </a>
                        </li>
                    @endforeach
                </ul>
            </section>
        @empty
            <p class="text-gray-500">{{ $search !== '' ? 'Žiadny kanál s takým názvom sme nenašli.' : 'Zoznam je zatiaľ prázdny.' }}</p>
        @endforelse
        </div>
    </div>
@endsection

@section('script')
    <script nonce="{{ csp_nonce() }}">
        // Hľadanie počas písania: stiahne tú istú stránku s ?search= a vymení
        // len výsledky, takže pole nestratí fokus. Hľadá server, lebo siaha aj
        // na kanály, ktoré v zozname na stránke nie sú. Vue pri štarte prekreslí
        // #app, preto delegované udalosti.
        (function () {
            var timer, request;

            document.addEventListener('input', function (e) {
                var form = e.target.closest('[data-canal-search]');
                if (!form) return;

                clearTimeout(timer);
                timer = setTimeout(function () {
                    var url = new URL(form.action);
                    var term = e.target.value.trim();
                    if (term) url.searchParams.set('search', term);

                    // Staršia odpoveď nesmie prepísať novšiu.
                    if (request) request.abort();
                    request = new AbortController();

                    fetch(url, { signal: request.signal })
                        .then(function (response) {
                            if (!response.ok) throw new Error(response.status);
                            return response.text();
                        })
                        .then(function (html) {
                            var page = new DOMParser().parseFromString(html, 'text/html');
                            document.querySelector('[data-canal-results]')
                                .replaceWith(page.querySelector('[data-canal-results]'));
                            history.replaceState(history.state, '', url);
                        })
                        .catch(function () {
                            // Prerušená alebo zlyhaná požiadavka: ostane posledný
                            // výpis, Enter formulár odošle normálne.
                        });
                }, 250);
            });
        })();
    </script>
@endsection
