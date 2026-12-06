{{--
    Pás krátkych videí na titulke. Stojí v mriežke príspevkov cez celú šírku;
    zámerne to nie je <article>, aby ho „Načítať ďalšie" nebralo ako kartu.

    Očakáva: $shorts (kolekcia Post).
--}}
<section class="col-span-full min-w-0 border-y border-(--ar-line) py-4" aria-labelledby="shorts-title" data-shorts>
    <div class="mb-3 flex items-center justify-between gap-3">
        <h2 id="shorts-title" class="ar-display flex items-center gap-2 text-lg font-bold">
            <i class="ph-fill ph-lightning text-(--ar-accent)" aria-hidden="true"></i> Krátke videá
        </h2>

        {{-- Na dotykovom displeji sa pás posúva prstom, šípky sú len pre širšie. --}}
        <div class="hidden gap-2 md:flex">
            <button type="button" class="ar-tab" data-shorts-scroll="-1" aria-label="Predchádzajúce krátke videá">
                <i class="ph ph-caret-left" aria-hidden="true"></i>
            </button>
            <button type="button" class="ar-tab" data-shorts-scroll="1" aria-label="Ďalšie krátke videá">
                <i class="ph ph-caret-right" aria-hidden="true"></i>
            </button>
        </div>
    </div>

    <ul class="ar-shorts" data-shorts-track>
        @foreach ($shorts as $short)
            @php
                $image = $short->images->first();
                $srcset = $image?->srcset('webp') ?? $image?->srcset('jpg');
                // Titulok zložený len z emoji či hashtagov po očistení ostane prázdny.
                $shortTitle = trim((string) $short->title) !== '' ? $short->title : 'Video z kanála ' . $short->canal->title;
            @endphp

            <li class="ar-short">
                <a href="{{ route('post.show', [$short->id, $short->slug]) }}" class="group block" title="{{ $shortTitle }}"
                   @if ($short->video_id && $short->video_available !== false) data-short-video="{{ $short->video_id }}" @endif>
                    <span class="ar-short__frame">
                        {{-- Náhľad je 16:9 s videom na výšku uprostred, preto sa orezáva
                             na stred a sizes pýta oveľa širší obrázok, než je karta. --}}
                        <img src="data:image/gif;base64,R0lGODlhAQABAIAAAAAAAP///yH5BAEAAAAALAAAAAABAAEAAAIBRAA7"
                             data-src="{{ $short->thumbImage }}"
                             @if ($srcset) data-srcset="{{ $srcset }}" data-sizes="540px" @endif
                             alt=""
                             class="lazyload">
                        <span class="absolute bottom-2 right-2 rounded-sm bg-black/75 px-1.5 py-0.5 text-[.65rem] font-medium tabular-nums text-white">
                            {{ $short->video_duration }}
                        </span>
                    </span>
                    <span class="ar-display ar-clamp-2 mt-2 text-[.8rem] font-semibold leading-snug transition-colors group-hover:text-(--ar-accent)">
                        {{ $shortTitle }}
                    </span>
                </a>
                <span class="mt-1 block truncate text-xs text-gray-500">{{ $short->canal->title }}</span>
            </li>
        @endforeach
    </ul>
</section>
