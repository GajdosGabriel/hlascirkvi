@extends('layouts.app')

@php
    /* Značky pre vyhľadávače a náhľady odkazov skladá partials/meta. */
    $seo = [
        'title' => 'Živé online prenosy bohoslužieb a svätých omší',
        'description' => 'Aktuálne, plánované a posledné živé online prenosy bohoslužieb, svätých omší a podujatí z kostolov a zborov '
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
        padding-bottom:28px;
        margin-bottom:32px
    }
    .streams-hero h1 {
        font-size:clamp(2rem,5vw,3.25rem);
        font-weight:800;
        line-height:1.12;
        margin:12px 0 14px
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
        margin:0 0 24px
    }
    .streams-nav .ar-tab.is-active {
        background:var(--ar-accent);
        border-color:var(--ar-accent);
        color:#fff
    }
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

    .live-section {
        margin-bottom:44px;
        scroll-margin-top:96px
    }
    .live-section-head {
        display:flex;
        align-items:center;
        justify-content:space-between;
        gap:16px;
        margin-bottom:18px
    }
    .live-section-head h2 {
        display:inline-flex;
        align-items:center;
        gap:10px;
        font-size:1.375rem;
        font-weight:800;
        margin:0
    }
    .live-dot {
        width:10px;
        height:10px;
        border-radius:50%;
        background:#c50000;
        box-shadow:0 0 0 4px rgba(197,0,0,.18);
        flex-shrink:0
    }
    .live-count {
        font-family:inherit;
        font-size:.8125rem;
        font-weight:700;
        color:var(--ar-ink-soft);
        background:var(--ar-paper-deep);
        border-radius:999px;
        padding:2px 9px
    }
    .streams-quiet {
        display:inline-flex;
        align-items:center;
        gap:10px;
        padding:12px 16px;
        border:1px solid var(--ar-line);
        border-radius:12px;
        background:#fff;
        color:var(--ar-ink-soft);
        font-size:.875rem;
        line-height:1.5
    }
    .streams-quiet-dot {
        width:8px;
        height:8px;
        border-radius:50%;
        background:var(--ar-ink-soft);
        opacity:.45;
        flex-shrink:0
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
        padding:14px;
        transition:border-color .15s ease
    }
    .live-card:hover {
        border-color:color-mix(in srgb,var(--ar-accent) 40%,var(--ar-line))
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
    .live-card-canal {
        color:var(--ar-ink-soft);
        font-weight:600
    }
    .live-card-canal:hover {
        color:var(--ar-accent)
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
    .stream-heading h3 {
        font-size:1.125rem;
        font-weight:700;
        margin:0;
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
        position:relative;
        aspect-ratio:16/9;
        overflow:hidden;
        border-radius:10px;
        background:var(--ar-paper-deep)
    }
    .stream-player>a {
        position:relative;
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
    .stream-play-overlay {
        position:absolute;
        inset:0;
        margin:auto;
        width:52px;
        height:52px;
        display:grid;
        place-items:center;
        border-radius:50%;
        background:rgba(18,16,14,.72);
        color:#fff;
        font-size:1.15rem;
        transition:transform .15s ease,background .15s ease
    }
    .stream-player>a:hover .stream-play-overlay {
        transform:scale(1.07);
        background:var(--ar-accent)
    }
    .stream-duration {
        position:absolute;
        right:8px;
        bottom:8px;
        padding:3px 7px;
        border-radius:6px;
        background:rgba(18,16,14,.82);
        color:#fff;
        font-size:.72rem;
        font-weight:700;
        letter-spacing:.01em
    }
    .stream-meta {
        display:flex;
        flex-wrap:wrap;
        align-items:center;
        gap:10px;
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
    .stream-archive h4 {
        font-size:.75rem;
        letter-spacing:.09em;
        text-transform:uppercase;
        font-weight:700;
        color:var(--ar-ink-soft);
        margin:0 0 12px
    }
    .stream-archive li+li {
        border-top:1px solid var(--ar-line)
    }
    .stream-archive-link {
        display:flex;
        align-items:flex-start;
        gap:12px;
        padding:15px 0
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
        margin-top:5px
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
        padding:32px 24px;
        border:1px dashed var(--ar-line);
        border-radius:12px;
        color:var(--ar-ink-soft);
        line-height:1.7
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
            if (window.arMountYtPlayer) {
                window.arMountYtPlayer(a, {
                    videoId: a.dataset.liveVideo,
                    title: a.title || 'Živý prenos',
                    compact: true,
                });
                return;
            }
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
        <p class="streams-intro">Aktuálne, plánované a posledné živé vysielania kostolov, zborov a spoločenstiev, ktoré sledujeme. Buďte súčasťou spoločenstva aj vtedy, keď sa nemôžete zúčastniť osobne.</p>
    </header>

    <section class="live-section" aria-labelledby="prave-vysielaju">
        <div class="live-section-head">
            <h2 id="prave-vysielaju" class="ar-display">
                @if ($live->isNotEmpty())
                    <span class="live-dot" aria-hidden="true"></span>
                @endif
                Práve vysielajú
                @if ($live->isNotEmpty())
                    <span class="live-count">{{ $live->count() }}</span>
                @endif
            </h2>
        </div>
        @if ($live->isNotEmpty())
            <div class="live-grid">
                @foreach ($live as $video)
                    @include('pages._live-card', ['mode' => 'live'])
                @endforeach
            </div>
        @else
            <div class="streams-quiet">
                <span class="streams-quiet-dot" aria-hidden="true"></span>
                <span>Momentálne nikto nevysiela — zoznam obnovujeme každých 10 minút.</span>
            </div>
        @endif
    </section>

    @if ($upcoming->isNotEmpty())
        <section class="live-section" aria-labelledby="planovane-zive">
            <div class="live-section-head">
                <h2 id="planovane-zive" class="ar-display">
                    Plánované živé prenosy
                    <span class="live-count">{{ $upcoming->count() }}</span>
                </h2>
            </div>
            <div class="live-grid">
                @foreach ($upcoming as $video)
                    @include('pages._live-card', ['mode' => 'upcoming'])
                @endforeach
            </div>
        </section>
    @endif

    <section class="live-section" id="posledne-zive" aria-labelledby="posledne-zive-nadpis">
        <div class="live-section-head">
            <h2 id="posledne-zive-nadpis" class="ar-display">Posledné živé prenosy</h2>
        </div>

        @if ($recentCanals->isNotEmpty())
            <nav class="streams-nav" aria-label="Filtrovať podľa spoločenstva">
                <a class="ar-tab {{ $selectedCanalId === null ? 'is-active' : '' }}" href="{{ route('online-prenosy') }}#posledne-zive">Všetky spoločenstvá</a>
                @foreach ($recentCanals as $canal)
                    <a class="ar-tab {{ $selectedCanalId === (int) $canal->id ? 'is-active' : '' }}" href="{{ route('online-prenosy', ['spolocenstvo' => $canal->id]) }}#posledne-zive">{{ $canal->title }}</a>
                @endforeach
            </nav>
        @endif

        @if ($recent->isEmpty())
            <div class="streams-empty">Záznamy živých prenosov sa práve načítavajú.</div>
        @elseif ($selectedCanalId !== null)
            @php($latest = $recent->first())
            @php($latestPost = $latest->relationLoaded('post') ? $latest->post : null)
            @php($latestAt = $latest->startsAtLocal())
            <section class="stream" aria-labelledby="kanal-{{ $latest->canal->id }}">
                <header class="stream-heading">
                    <div class="stream-channel">
                        <span class="stream-icon" aria-hidden="true"><i class="ph ph-church"></i></span>
                        <h3 id="kanal-{{ $latest->canal->id }}"><a href="{{ route('organizations.show', [$latest->canal->id]) }}">{{ $latest->canal->title }}</a></h3>
                    </div>
                    <a class="stream-all" style="margin-top:0" href="{{ route('online-prenosy') }}#posledne-zive">Všetky spoločenstvá</a>
                </header>
                <div class="stream-grid">
                    <div class="stream-feature">
                        <div class="stream-player">
                            <a href="https://www.youtube.com/watch?v={{ $latest->video_id }}" title="{{ $latest->title }}" rel="noopener"
                               @if ($latest->embeddable) data-live-video="{{ $latest->video_id }}" @else target="_blank" @endif>
                                <img src="https://i.ytimg.com/vi/{{ $latest->video_id }}/hqdefault.jpg" alt="{{ $latest->title }}" loading="lazy">
                                <span class="stream-play-overlay" aria-hidden="true"><i class="ph-fill ph-play"></i></span>
                                @if ($latest->formattedDuration())
                                    <span class="stream-duration">{{ $latest->formattedDuration() }}</span>
                                @endif
                            </a>
                        </div>
                        <div class="stream-meta">
                            <span class="stream-label">Posledný živý prenos</span>
                            @if ($latestAt)
                                <time datetime="{{ $latestAt->toIso8601String() }}">{{ $latest->formattedBroadcastDate() }}</time>
                            @endif
                        </div>
                        <h3 class="stream-title ar-display">
                            @if ($latestPost)
                                <a href="{{ $latestPost->routeShow() }}">{{ $latest->title }}</a>
                            @else
                                {{ $latest->title }}
                            @endif
                        </h3>
                    </div>
                    <aside class="stream-archive" aria-label="Predchádzajúce živé prenosy – {{ $latest->canal->title }}">
                        <h4>Predchádzajúce živé prenosy</h4>
                        <ul>
                            @forelse ($recent->skip(1)->take(6) as $previous)
                                @php($prevPost = $previous->relationLoaded('post') ? $previous->post : null)
                                @php($prevAt = $previous->startsAtLocal())
                                <li>
                                    <a class="stream-archive-link"
                                       href="{{ $prevPost ? $prevPost->routeShow() : 'https://www.youtube.com/watch?v=' . $previous->video_id }}"
                                       @if (! $prevPost) target="_blank" rel="noopener" @endif>
                                        <span class="stream-play" aria-hidden="true"><i class="ph-fill ph-play"></i></span>
                                        <span>
                                            <span class="stream-archive-title">{{ $previous->title }}</span>
                                            <span class="stream-date">
                                                @if ($prevAt)
                                                    <time datetime="{{ $prevAt->toIso8601String() }}">{{ $previous->formattedBroadcastDate() }}</time>
                                                @endif
                                                @if ($previous->formattedDuration())
                                                    · {{ $previous->formattedDuration() }}
                                                @endif
                                            </span>
                                        </span>
                                    </a>
                                </li>
                            @empty
                                <li class="stream-date">Ďalšie záznamy pribudnú po odvysielaní.</li>
                            @endforelse
                        </ul>
                        <a class="stream-all" href="{{ route('organizations.show', [$latest->canal->id]) }}">Všetky príspevky spoločenstva <span aria-hidden="true">→</span></a>
                    </aside>
                </div>
            </section>
        @else
            <div class="live-grid">
                @foreach ($recent as $video)
                    @include('pages._live-card', ['mode' => 'recent'])
                @endforeach
            </div>
        @endif
    </section>
</div>
@endsection
