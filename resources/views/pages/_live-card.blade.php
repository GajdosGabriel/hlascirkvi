<article class="live-card">
    <div class="stream-player">
        {{-- Video so zakázaným vkladaním sa dá pozrieť len na YouTube. --}}
        <a href="https://www.youtube.com/watch?v={{ $video->id }}" title="{{ $video->title }}" rel="noopener"
           @if ($video->embeddable) data-live-video="{{ $video->id }}" @else target="_blank" @endif>
            <img src="https://i.ytimg.com/vi/{{ $video->id }}/hqdefault.jpg" alt="{{ $video->title }}" loading="lazy">
        </a>
    </div>
    <div class="stream-meta">
        @if ($isLive)
            <span class="live-badge">NAŽIVO</span>
        @elseif ($video->starts_at)
            <time class="stream-label" datetime="{{ $video->starts_at->toIso8601String() }}">{{ $video->starts_at->format('d. m. Y H:i') }}</time>
        @endif
        <a href="{{ route('organizations.show', [$video->canal->id]) }}">{{ $video->canal->title }}</a>
    </div>
    <h3 class="stream-title ar-display">{{ $video->title }}</h3>
</article>
