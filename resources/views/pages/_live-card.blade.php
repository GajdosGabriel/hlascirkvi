@php
    $mode = $mode ?? (($isLive ?? false) ? 'live' : 'upcoming');
    $startsAt = $video->startsAtLocal();
    $duration = $mode === 'recent' ? $video->formattedDuration() : null;
    $post = $mode === 'recent' && $video->relationLoaded('post') ? $video->post : null;
@endphp
<article class="live-card">
    <div class="stream-player">
        {{-- Video so zakázaným vkladaním sa dá pozrieť len na YouTube. --}}
        <a href="https://www.youtube.com/watch?v={{ $video->video_id }}" title="{{ $video->title }}" rel="noopener"
           @if ($video->embeddable) data-live-video="{{ $video->video_id }}" @else target="_blank" @endif>
            <img src="https://i.ytimg.com/vi/{{ $video->video_id }}/hqdefault.jpg" alt="{{ $video->title }}" loading="lazy">
            <span class="stream-play-overlay" aria-hidden="true"><i class="ph-fill ph-play"></i></span>
            @if ($duration)
                <span class="stream-duration">{{ $duration }}</span>
            @endif
        </a>
    </div>
    <div class="stream-meta">
        @if ($mode === 'live')
            <span class="live-badge">NAŽIVO</span>
            @if ($startsAt)
                <time datetime="{{ $startsAt->toIso8601String() }}">od {{ $startsAt->format('H:i') }}</time>
            @endif
        @elseif ($mode === 'upcoming' && $startsAt)
            <time class="stream-label" datetime="{{ $startsAt->toIso8601String() }}">{{ $video->formattedSchedule() }}</time>
        @elseif ($startsAt)
            <time datetime="{{ $startsAt->toIso8601String() }}">{{ $video->formattedBroadcastDate() }}</time>
        @endif
        <a class="live-card-canal" href="{{ route('organizations.show', [$video->canal->id]) }}">{{ $video->canal->title }}</a>
    </div>
    <h3 class="stream-title ar-display">
        @if ($post)
            <a href="{{ $post->routeShow() }}">{{ $video->title }}</a>
        @else
            {{ $video->title }}
        @endif
    </h3>
</article>
