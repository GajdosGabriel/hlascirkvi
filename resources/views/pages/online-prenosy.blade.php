@extends('layouts.app')

@php
    /* Značky pre vyhľadávače a náhľady odkazov skladá partials/meta. */
    $seo = [
        'title' => 'Živé online prenosy bohoslužieb a svätých omší',
        'description' => 'Živé online prenosy bohoslužieb, svätých omší a podujatí z kostolov a zborov '
            . 'na Slovensku. Sledujte online, keď sa nemôžete zúčastniť osobne.',
        'jsonld' => [
            \App\Support\Seo::breadcrumbs([
                ['Hlas Cirkvi', url('/')],
                ['Priame prenosy', route('online-prenosy')],
            ]),
        ],
    ];
@endphp

@section('body-class', 'ar-body')
@section('headerCSS')
<style nonce="{{ csp_nonce() }}">
.streams {
        max-width:1152px;
        margin:auto;
        padding:44px 24px 72px
    }
    .streams a:focus-visible {
        outline:3px solid var(--ar-accent);
        outline-offset:4px
    }
    .streams-hero {
        border-bottom:1px solid var(--ar-line);
        padding-bottom:32px;
        margin-bottom:32px
    }
    .streams-hero h1 {
        font-size:clamp(2rem,5vw,3.25rem);
        font-weight:800;
        line-height:1.12;
        margin:12px 0 16px
    }
    .streams-intro {
        max-width:640px;
        color:var(--ar-ink-soft);
        line-height:1.8
    }
    .streams-nav {
        display:flex;
        flex-wrap:wrap;
        gap:8px;
        margin-top:24px
    }
    /* Na mobile by zalomené čipy všetkých spoločenstiev zabrali celú prvú
       obrazovku — jeden riadok posúvaný do strany, blednúci okraj napovie,
       že pokračuje (rovnako ako .ar-viewbar na úvodnej stránke). */
    @media (max-width:639px) {
        .streams-nav {
            flex-wrap:nowrap;
            overflow-x:auto;
            margin-right:-16px;
            padding-right:32px;
            scrollbar-width:none;
            -webkit-mask-image:linear-gradient(to right,#000 85%,transparent);
                    mask-image:linear-gradient(to right,#000 85%,transparent)
        }
        .streams-nav::-webkit-scrollbar { display:none }
    }

.stream {
        background:#fff;
        border:1px solid var(--ar-line);
        border-radius:16px;
        margin-bottom:28px;
        scroll-margin-top:96px
    }
    .stream-heading {
        display:flex;
        align-items:center;
        justify-content:space-between;
        gap:16px;
        padding:22px 26px;
        border-bottom:1px solid var(--ar-line)
    }
    .stream-channel {
        display:flex;
        align-items:center;
        gap:12px;
        min-width:0
    }
    .stream-icon {
        display:grid;
        place-items:center;
        flex:0 0 40px;
        height:40px;
        border-radius:12px;
        background:var(--ar-accent-soft);
        color:var(--ar-accent)
    }
    .stream-heading h2 {
        font-size:1.125rem;
        font-weight:700;
        overflow-wrap:anywhere
    }
    .stream-channel a:hover,.stream-title a:hover {
        color:var(--ar-accent)
    }

.stream-grid {
        display:grid;
        grid-template-columns:minmax(0,1.9fr) minmax(0,1fr)
    }
    .stream-feature {
        min-width:0;
        padding:24px
    }
    .stream-player {
        aspect-ratio:16/9;
        overflow:hidden;
        border-radius:10px;
        background:var(--ar-paper-deep)
    }
    .stream-player>a {
        display:block;
        height:100%
    }
    .stream-player iframe,.stream-player img {
        display:block;
        width:100%;
        height:100%;
        border:0;
        object-fit:cover
    }
    .stream-meta {
        display:flex;
        flex-wrap:wrap;
        align-items:center;
        gap:12px;
        margin:20px 0 10px;
        font-size:.75rem;
        color:var(--ar-ink-soft)
    }
    .stream-label {
        color:var(--ar-accent);
        font-weight:700;
        background:var(--ar-accent-soft);
        border-radius:4px;
        padding:4px 8px
    }
    .stream-title {
        font-size:1.25rem;
        font-weight:700;
        line-height:1.45;
        overflow-wrap:anywhere
    }

.stream-archive {
        min-width:0;
        border-left:1px solid var(--ar-line);
        padding:26px 24px
    }
    .stream-archive h3 {
        font-size:.75rem;
        letter-spacing:.09em;
        text-transform:uppercase;
        font-weight:700;
        color:var(--ar-ink-soft);
        margin-bottom:12px
    }
    .stream-archive li+li {
        border-top:1px solid var(--ar-line)
    }
    .stream-archive-link {
        display:flex;
        align-items:flex-start;
        gap:12px;
        padding:17px 0
    }
    .stream-play {
        flex:0 0 30px;
        height:30px;
        display:grid;
        place-items:center;
        border-radius:50%;
        background:var(--ar-paper);
        color:var(--ar-ink-soft);
        font-size:.6rem
    }
    .stream-archive-link:hover {
        color:var(--ar-accent)
    }
    .stream-archive-link:hover .stream-play {
        background:var(--ar-accent-soft);
        color:var(--ar-accent)
    }
    .stream-archive-title {
        display:block;
        font-size:.875rem;
        line-height:1.5;
        font-weight:600;
        overflow-wrap:anywhere
    }
    .stream-date {
        display:block;
        font-size:.75rem;
        color:var(--ar-ink-soft);
        margin-top:6px
    }
    .stream-all {
        display:inline-flex;
        align-items:center;
        gap:8px;
        font-size:.8125rem;
        font-weight:700;
        color:var(--ar-accent);
        margin-top:18px
    }
    .stream-all:hover {
        text-decoration:underline
    }
    .streams-empty {
        padding:40px 24px;
        border:1px dashed var(--ar-line);
        border-radius:12px;
        color:var(--ar-ink-soft);
        line-height:1.7
    }

.live-section {
        margin-bottom:44px
    }
    .live-section>h2 {
        font-size:1.375rem;
        font-weight:800;
        margin-bottom:18px
    }
    .live-grid {
        display:grid;
        grid-template-columns:repeat(auto-fill,minmax(min(100%,320px),1fr));
        gap:20px
    }
    .live-card {
        min-width:0;
        background:#fff;
        border:1px solid var(--ar-line);
        border-radius:16px;
        padding:14px
    }
    .live-badge {
        color:#fff;
        font-weight:700;
        background:#c50000;
        border-radius:4px;
        padding:4px 8px
    }
    .live-card .stream-meta {
        margin:14px 0 8px
    }
    .live-card .stream-title {
        font-size:1rem
    }

@media(max-width:767px) {
        .streams {
        padding:28px 16px 48px
    }
    .stream-grid {
        grid-template-columns:minmax(0,1fr)
    }
    .stream-heading,.stream-feature {
        padding:18px
    }
    .stream-archive {
        border-left:0;
        border-top:1px solid var(--ar-line);
        padding:22px 18px
    }

    }
</style>
@endsection

@section('script')
    <script nonce="{{ csp_nonce() }}">
        // Prehrávač sa načíta až po kliknutí. Vue pri štarte prekreslí #app,
        // preto delegovaná udalosť.
        document.addEventListener('click', function (e) {
            var a = e.target.closest('a[data-live-video]');
            if (!a || e.metaKey || e.ctrlKey || e.shiftKey || e.button !== 0) return;

            e.preventDefault();
            var iframe = document.createElement('iframe');
            iframe.src = 'https://www.youtube-nocookie.com/embed/' + encodeURIComponent(a.dataset.liveVideo) + '?autoplay=1&rel=0';
            iframe.title = a.title;
            iframe.allow = 'autoplay; encrypted-media; picture-in-picture';
            iframe.allowFullscreen = true;
            a.replaceWith(iframe);
        });
    </script>
@endsection

@section('content')
<div class="streams">
    <header class="streams-hero">
        <p class="ar-kicker">Viera nás spája</p>
        <h1 class="ar-display">Živé online prenosy</h1>
        <p class="streams-intro">Čo práve vysielajú kostoly, zbory a spoločenstvá, ktoré sledujeme. Buďte súčasťou spoločenstva aj vtedy, keď sa nemôžete zúčastniť osobne.</p>
    </header>

    <section class="live-section" aria-labelledby="prave-vysielaju">
        <h2 id="prave-vysielaju" class="ar-display">Práve vysielajú</h2>
        @if ($live->isNotEmpty())
            <div class="live-grid">
                @foreach ($live as $video)
                    @include('pages._live-card', ['isLive' => true])
                @endforeach
            </div>
        @else
            <div class="streams-empty">Momentálne nikto nevysiela. Zoznam obnovujeme každých 10 minút.</div>
        @endif
    </section>

    @if ($upcoming->isNotEmpty())
        <section class="live-section" aria-labelledby="najblizsie">
            <h2 id="najblizsie" class="ar-display">Najbližšie ohlásené</h2>
            <div class="live-grid">
                @foreach ($upcoming as $video)
                    @include('pages._live-card', ['isLive' => false])
                @endforeach
            </div>
        </section>
    @endif

    @if ($posts->isNotEmpty())
        <section class="live-section" aria-labelledby="zaznamy">
            <h2 id="zaznamy" class="ar-display">Nedávne záznamy</h2>
            <nav class="streams-nav" aria-label="Vybrať spoločenstvo">
                @foreach ($posts as $canalId => $broadcasts)
                    <a class="ar-tab" href="#spolocenstvo-{{ $canalId }}">{{ $broadcasts->first()->canal->title }}</a>
                @endforeach
            </nav>
        </section>
    @endif
    @foreach ($posts as $canalId => $broadcasts)
        @php($post = $broadcasts->first())
        <section class="stream" id="spolocenstvo-{{ $canalId }}" aria-labelledby="kanal-{{ $canalId }}">
            <header class="stream-heading">
                <div class="stream-channel">
                    <span class="stream-icon" aria-hidden="true"><i class="ph ph-church"></i></span>
                    <h2 id="kanal-{{ $canalId }}"><a href="{{ route('organizations.show', [$post->canal->id]) }}">{{ $post->canal->title }}</a></h2>
                </div>
                @can('update', $post)
                    <article-dropdown :post="{{ $post }}"></article-dropdown>
                @endcan
            </header>
            <div class="stream-grid">
                <div class="stream-feature">
                    <div class="stream-player">
                        @if ($post->video_id)
                            <iframe src="https://www.youtube.com/embed/{{ $post->video_id }}?rel=0" title="{{ $post->title }}" loading="lazy" allow="accelerometer; autoplay; clipboard-write; encrypted-media; gyroscope; picture-in-picture" allowfullscreen></iframe>
                        @else
                            <a href="{{ $post->routeShow() }}"><img src="{{ url($post->thumb_image) }}" alt="{{ $post->title }}" loading="lazy"></a>
                        @endif
                    </div>
                    <div class="stream-meta">
                        <span class="stream-label">Najnovší záznam</span>
                        <time datetime="{{ $post->created_at->format('Y-m-d') }}">{{ $post->created_at->format('d. m. Y') }}</time>
                    </div>
                    <h3 class="stream-title ar-display"><a href="{{ $post->routeShow() }}">{{ $post->title }}</a></h3>
                </div>
                <aside class="stream-archive" aria-label="Archív prenosov – {{ $post->canal->title }}">
                    <h3>Predchádzajúce prenosy</h3>
                    <ul>
                        @forelse ($broadcasts->skip(1)->take(4) as $previousPost)
                            <li>
                                <a class="stream-archive-link" href="{{ $previousPost->routeShow() }}">
                                    <span class="stream-play" aria-hidden="true"><i class="ph-fill ph-play"></i></span>
                                    <span>
                                        <span class="stream-archive-title">{{ $previousPost->title }}</span>
                                        <time class="stream-date" datetime="{{ $previousPost->created_at->format('Y-m-d') }}">{{ $previousPost->created_at->format('d. m. Y') }}</time>
                                    </span>
                                </a>
                            </li>
                        @empty
                            <li class="stream-date">Ďalšie záznamy pribudnú po odvysielaní.</li>
                        @endforelse
                    </ul>
                    <a class="stream-all" href="{{ route('organizations.show', [$post->canal->id]) }}">Všetky príspevky spoločenstva <span aria-hidden="true">→</span></a>
                </aside>
            </div>
        </section>
    @endforeach
</div>
@endsection
