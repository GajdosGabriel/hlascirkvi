<?php

namespace App\Services\Youtube;

use App\Models\Canal;
use Carbon\Carbon;
use Illuminate\Http\Client\Pool;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

/**
 * Čo práve vysiela (a čo je ohlásené) na sledovaných YouTube kanáloch.
 *
 * Nové videá sa hľadajú v RSS kanála, ktoré nestojí kvótu; stav potom povie
 * videos.list (1 jednotka za 50 videí). Video, ktoré nevysiela ani nie je
 * ohlásené, sa druhýkrát nepýta. Keď RSS kanála zlyhá, zoznam videí dodá
 * playlistItems (1 jednotka).
 *
 * Výsledok je len v cache: po jej vymazaní ho ďalší beh poskladá znova.
 */
class LiveBroadcasts
{
    private const KEY = 'youtube:live';

    private const FEED = 'https://www.youtube.com/feeds/videos.xml?channel_id=';

    /** Starší výsledok sa neukazuje — plánovač nebeží a prenos už mohol skončiť. */
    private const STALE_MINUTES = 35;

    /** Ohlásený prenos, ktorý sa nezačal ani tri hodiny po termíne, je opustený. */
    private const LATE_HOURS = 3;

    private const UPCOMING_DAYS = 14;

    public function __construct(private YoutubeApi $api)
    {
    }

    /** Práve vysielané, najnovšie začaté prvé. */
    public function live(): Collection
    {
        return $this->current('live')->sortByDesc('starts_at')->values();
    }

    /** Ohlásené v najbližších dňoch, najskoršie prvé. */
    public function upcoming(): Collection
    {
        return $this->current('upcoming')
            ->filter(fn ($video) => $video->starts_at?->between(
                now()->subHours(self::LATE_HOURS),
                now()->addDays(self::UPCOMING_DAYS),
            ))
            ->sortBy('starts_at')->values();
    }

    /**
     * @return int počet práve vysielaných
     *
     * @throws YoutubeApiException keď API odmietne; ostáva predošlý výsledok
     */
    public function refresh(): int
    {
        $channels = Canal::without('favorites')
            ->whereNotNull('published')
            ->whereNull('youtube_disabled_at')
            ->notPaused()
            ->whereNotNull('youtube_channel')
            ->where('youtube_channel', '<>', '')
            ->pluck('youtube_channel', 'id');

        $state = Cache::get(self::KEY, []);
        $tracked = $state['videos'] ?? [];
        $finished = array_flip($state['finished'] ?? []);

        // video => kanál portálu; sledované prenosy sa overujú, aj keď už
        // z RSS vypadli (nepretržité vysielanie).
        $candidates = [];
        foreach ($tracked as $id => $video) {
            if ($channels->has($video['canal_id'])) {
                $candidates[$id] = $video['canal_id'];
            }
        }

        foreach ($this->recentVideoIds($channels->all()) as $canalId => $ids) {
            foreach ($ids as $id) {
                $candidates[$id] ??= $canalId;
            }
        }

        $details = $this->api->videos(
            array_keys(array_diff_key($candidates, $finished)),
            'snippet,status,liveStreamingDetails',
        );

        $videos = [];
        foreach ($details as $id => $item) {
            $status = $item->snippet->liveBroadcastContent ?? 'none';

            if ($status !== 'live' && $status !== 'upcoming') {
                $finished[$id] = true;

                continue;
            }

            if (($item->status->privacyStatus ?? 'public') !== 'public') {
                continue;
            }

            $videos[$id] = [
                'canal_id' => $candidates[$id],
                'title' => $item->snippet->title ?? '',
                'status' => $status,
                'starts_at' => $item->liveStreamingDetails->actualStartTime
                    ?? $item->liveStreamingDetails->scheduledStartTime ?? null,
                'embeddable' => (bool) ($item->status->embeddable ?? true),
            ];
        }

        Cache::put(self::KEY, [
            'checked_at' => now()->timestamp,
            'videos' => $videos,
            // Pamätajú sa len videá, ktoré sa ešte môžu objaviť v zozname.
            'finished' => array_map('strval', array_keys(array_intersect_key($finished, $candidates))),
        ], now()->addDays(2));

        return count(array_filter($videos, fn ($video) => $video['status'] === 'live'));
    }

    /**
     * @param  array<int, string>  $channels  kanál portálu => ID YouTube kanála
     * @return array<int, string[]>
     */
    private function recentVideoIds(array $channels): array
    {
        $responses = Http::pool(fn (Pool $pool) => array_map(
            fn ($canalId) => $pool->as((string) $canalId)->timeout(10)->get(self::FEED . $channels[$canalId]),
            array_keys($channels),
        ));

        $result = [];

        foreach ($channels as $canalId => $channelId) {
            $response = $responses[(string) $canalId] ?? null;

            if ($response instanceof Response && $response->successful()) {
                preg_match_all('~<yt:videoId>([A-Za-z0-9_-]{11})</yt:videoId>~', $response->body(), $matches);
                $result[$canalId] = $matches[1];

                continue;
            }

            try {
                $items = $this->api->playlistItems(YoutubeApi::uploadsPlaylistId($channelId), null, 15)->items;
                $result[$canalId] = array_values(array_filter(array_map([VideoId::class, 'from'], $items)));
            } catch (YoutubeApiException $e) {
                if ($e->stopsRun()) {
                    throw $e;
                }
                // Kanál bez videí alebo zrušený — ostatné sa skontrolujú.
            }
        }

        return $result;
    }

    private function current(string $status): Collection
    {
        $state = Cache::get(self::KEY, []);

        if (($state['checked_at'] ?? 0) < now()->subMinutes(self::STALE_MINUTES)->timestamp) {
            return collect();
        }

        $videos = array_filter($state['videos'], fn ($video) => $video['status'] === $status);

        if (! $videos) {
            return collect();
        }

        // Kanál mohol byť medzitým skrytý alebo zmazaný.
        $canals = Canal::without('favorites')->whereNotNull('published')
            ->whereKey(array_column($videos, 'canal_id'))->get()->keyBy('id');

        return collect($videos)
            ->filter(fn ($video) => $canals->has($video['canal_id']))
            ->map(fn ($video, $id) => (object) [
                'id' => (string) $id,
                'title' => $video['title'],
                'canal' => $canals[$video['canal_id']],
                'starts_at' => $video['starts_at']
                    ? Carbon::parse($video['starts_at'])->timezone(config('app.timezone'))
                    : null,
                'embeddable' => $video['embeddable'],
            ])->values();
    }
}
