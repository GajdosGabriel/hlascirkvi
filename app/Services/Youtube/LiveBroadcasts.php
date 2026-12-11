<?php

namespace App\Services\Youtube;

use App\Models\Canal;
use App\Models\LiveBroadcast;
use App\Models\Post;
use Carbon\Carbon;
use Illuminate\Http\Client\Pool;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

/**
 * Živé, plánované a posledné odvysielané prenosy na sledovaných YouTube kanáloch.
 *
 * Každých 10 minút (`youtube:live`) skontroluje RSS kanálov (0 kvóty) a už
 * sledované živé/ohlásené prenosy cez videos.list (1 jednotka za 50 videí).
 * Keď prenos skončí, hneď sa preklopí na záznam (`completed`).
 *
 * Pravidelný beh s `--archive` (každé 2 hodiny) prejde aj záložku Živé na
 * YouTube (`UULV…` playlist), aby zachytil ohlásené prenosy vytlačené z RSS
 * bežnými videami/Shorts a doplnil archív skutočných živých záznamov.
 */
class LiveBroadcasts
{
    private const KEY = 'youtube:live:v2';

    private const FEED = 'https://www.youtube.com/feeds/videos.xml?channel_id=';

    /** Starší výsledok pre `live`/`upcoming` sa neukazuje — plánovač nebeží. */
    private const STALE_MINUTES = 35;

    /** Ohlásený prenos, ktorý sa nezačal ani tri hodiny po termíne, je opustený. */
    private const LATE_HOURS = 3;

    private const UPCOMING_DAYS = 14;

    /** Ako staré záznamy živých prenosov ukazovať v sekcii „Posledné živé prenosy“. */
    private const RECENT_DAYS = 90;

    /** Po koľkých dňoch sa staré záznamy z tabuľky mažú. */
    private const PRUNE_DAYS = 180;

    /** Koľko položiek brať zo záložky Živé (UULV) pri synchronizácii archívu. */
    private const ARCHIVE_PER_CHANNEL = 10;

    public function __construct(private YoutubeApi $api)
    {
    }

    /** Práve vysielané, najnovšie začaté prvé. */
    public function live(): Collection
    {
        if ($this->isStale()) {
            return collect();
        }

        return LiveBroadcast::with('canal')
            ->where('status', LiveBroadcast::STATUS_LIVE)
            ->whereHas('canal', fn ($q) => $q->whereNotNull('published'))
            ->orderByDesc('starts_at')
            ->get();
    }

    /** Plánované v najbližších dňoch, najskoršie prvé. */
    public function upcoming(): Collection
    {
        if ($this->isStale()) {
            return collect();
        }

        return LiveBroadcast::with('canal')
            ->where('status', LiveBroadcast::STATUS_UPCOMING)
            ->whereBetween('starts_at', [
                now()->subHours(self::LATE_HOURS),
                now()->addDays(self::UPCOMING_DAYS),
            ])
            ->whereHas('canal', fn ($q) => $q->whereNotNull('published'))
            ->orderBy('starts_at')
            ->get();
    }

    /**
     * Posledné skutočne odvysielané živé prenosy (bez Shorts a bežných uploadov).
     * Bez filtra spoločenstva vracia najnovší živý prenos za každé aktívne
     * spoločenstvo (aby jeden kanál vysielajúci 10× denne nevytlačil ostatné).
     * Ak video už existuje ako zverejnený príspevok na portáli, pripojí ho do `$broadcast->post`.
     */
    public function recent(?int $canalId = null, int $limit = 24): Collection
    {
        if ($canalId === null) {
            $ranked = DB::table('live_broadcasts')
                ->join('canals', 'canals.id', '=', 'live_broadcasts.canal_id')
                ->where('live_broadcasts.status', LiveBroadcast::STATUS_COMPLETED)
                ->whereNotNull('live_broadcasts.ended_at')
                ->where('live_broadcasts.starts_at', '>=', now()->subDays(self::RECENT_DAYS))
                ->whereNotNull('canals.published')
                ->select('live_broadcasts.id')
                ->selectRaw('row_number() over (partition by live_broadcasts.canal_id order by live_broadcasts.starts_at desc) as poradie');

            $ids = DB::query()->fromSub($ranked, 'zoradene')
                ->where('poradie', 1)
                ->pluck('id')
                ->all();

            if ($ids === []) {
                return collect();
            }

            $broadcasts = LiveBroadcast::with('canal')
                ->whereIn('id', $ids)
                ->orderByDesc('starts_at')
                ->limit($limit)
                ->get();
        } else {
            $broadcasts = LiveBroadcast::with('canal')
                ->where('status', LiveBroadcast::STATUS_COMPLETED)
                ->whereNotNull('ended_at')
                ->where('starts_at', '>=', now()->subDays(self::RECENT_DAYS))
                ->where('canal_id', $canalId)
                ->whereHas('canal', fn ($q) => $q->whereNotNull('published'))
                ->orderByDesc('starts_at')
                ->limit($limit)
                ->get();
        }

        if ($broadcasts->isEmpty()) {
            return $broadcasts;
        }

        $posts = Post::published()
            ->available()
            ->without(['favorites', 'images', 'canal'])
            ->whereIn('video_id', $broadcasts->pluck('video_id'))
            ->get(['id', 'slug', 'canal_id', 'video_id'])
            ->keyBy('video_id');

        $broadcasts->each(fn (LiveBroadcast $b) => $b->setRelation('post', $posts->get($b->video_id)));

        return $broadcasts;
    }

    /**
     * Spoločenstvá, ktoré reálne vysielali naživo v posledných mesiacoch,
     * zoradené od najnovšieho prenosu.
     */
    public function recentCanals(): Collection
    {
        $rows = DB::table('live_broadcasts')
            ->join('canals', 'canals.id', '=', 'live_broadcasts.canal_id')
            ->where('live_broadcasts.status', LiveBroadcast::STATUS_COMPLETED)
            ->whereNotNull('live_broadcasts.ended_at')
            ->where('live_broadcasts.starts_at', '>=', now()->subDays(self::RECENT_DAYS))
            ->whereNotNull('canals.published')
            ->groupBy('canals.id', 'canals.title')
            ->orderByDesc(DB::raw('MAX(live_broadcasts.starts_at)'))
            ->select('canals.id', 'canals.title', DB::raw('COUNT(*) as broadcasts_count'))
            ->get();

        return $rows;
    }

    /**
     * @param  bool  $syncArchive  či prejsť aj záložku Živé (`UULV…`) na YouTube
     * @return int počet práve vysielaných
     *
     * @throws YoutubeApiException keď API odmietne; ostáva predošlý výsledok
     */
    public function refresh(bool $syncArchive = false): int
    {
        $channels = Canal::without('favorites')
            ->whereNotNull('published')
            ->whereNull('youtube_disabled_at')
            ->notPaused()
            ->whereNotNull('youtube_channel')
            ->where('youtube_channel', '<>', '')
            ->pluck('youtube_channel', 'id');

        $activeCanalIds = $channels->keys()->all();

        // Ak bol kanál skrytý alebo pozastavený, jeho live/upcoming už nesledujeme.
        LiveBroadcast::whereIn('status', [LiveBroadcast::STATUS_LIVE, LiveBroadcast::STATUS_UPCOMING])
            ->when($activeCanalIds !== [], fn ($q) => $q->whereNotIn('canal_id', $activeCanalIds))
            ->delete();

        $state = Cache::get(self::KEY, []);
        $finished = array_flip($state['finished'] ?? []);

        // Už sledované živé/ohlásené prenosy overujeme vždy, aj keď vypadli z RSS.
        $tracked = LiveBroadcast::whereIn('status', [LiveBroadcast::STATUS_LIVE, LiveBroadcast::STATUS_UPCOMING])
            ->whereIn('canal_id', $activeCanalIds)
            ->pluck('canal_id', 'video_id')
            ->all();

        $candidates = $tracked;

        foreach ($this->recentVideoIds($channels->all()) as $canalId => $ids) {
            foreach ($ids as $id) {
                $candidates[$id] ??= $canalId;
            }
        }

        if ($syncArchive) {
            foreach ($this->livePlaylistVideoIds($channels->all()) as $canalId => $ids) {
                foreach ($ids as $id) {
                    $candidates[$id] ??= $canalId;
                }
            }
        }

        // Už uložené dokončené záznamy s trvaním netreba znova pýtať.
        $knownCompleted = $candidates === []
            ? []
            : LiveBroadcast::where('status', LiveBroadcast::STATUS_COMPLETED)
                ->whereNotNull('ended_at')
                ->whereNotNull('duration')
                ->whereIn('video_id', array_keys($candidates))
                ->pluck('video_id')
                ->flip()
                ->all();

        $toFetch = array_keys(array_diff_key($candidates, $finished, $knownCompleted));
        $details = $toFetch === []
            ? []
            : $this->api->videos($toFetch, 'snippet,contentDetails,status,liveStreamingDetails');

        $now = now();

        foreach ($toFetch as $id) {
            $item = $details[$id] ?? null;

            if ($item === null) {
                // Video bolo zmazané alebo je súkromné.
                unset($tracked[$id]);
                LiveBroadcast::where('video_id', $id)->delete();
                $finished[$id] = true;

                continue;
            }

            $privacy = $item->status->privacyStatus ?? 'public';
            $status = $item->snippet->liveBroadcastContent ?? 'none';
            $lsd = $item->liveStreamingDetails ?? null;

            if ($privacy !== 'public') {
                LiveBroadcast::where('video_id', $id)->delete();
                $finished[$id] = true;

                continue;
            }

            if ($status === LiveBroadcast::STATUS_LIVE || $status === LiveBroadcast::STATUS_UPCOMING) {
                $startsAt = $lsd->actualStartTime ?? $lsd->scheduledStartTime ?? null;
                $parsedStart = $startsAt ? Carbon::parse($startsAt) : null;

                // Opustené ohlásené prenosy bez termínu alebo dávno po termíne nesledujeme.
                if ($status === LiveBroadcast::STATUS_UPCOMING
                    && ($parsedStart === null || $parsedStart->lt($now->copy()->subHours(self::LATE_HOURS)))) {
                    LiveBroadcast::where('video_id', $id)->delete();
                    $finished[$id] = true;

                    continue;
                }

                LiveBroadcast::updateOrCreate(
                    ['video_id' => (string) $id],
                    [
                        'canal_id' => $candidates[$id],
                        'title' => mb_substr((string) ($item->snippet->title ?? ''), 0, 255),
                        'status' => $status,
                        'starts_at' => $parsedStart,
                        'ended_at' => null,
                        'duration' => null,
                        'embeddable' => (bool) ($item->status->embeddable ?? true),
                        'checked_at' => $now,
                    ]
                );

                continue;
            }

            // Video nevysiela ani nie je ohlásené — druhýkrát sa už nepýta.
            $finished[$id] = true;

            $actualStart = $lsd->actualStartTime ?? null;
            $actualEnd = $lsd->actualEndTime ?? null;

            if ($actualStart && $actualEnd) {
                $duration = $item->contentDetails->duration ?? null;

                LiveBroadcast::updateOrCreate(
                    ['video_id' => (string) $id],
                    [
                        'canal_id' => $candidates[$id],
                        'title' => mb_substr((string) ($item->snippet->title ?? ''), 0, 255),
                        'status' => LiveBroadcast::STATUS_COMPLETED,
                        'starts_at' => Carbon::parse($actualStart),
                        'ended_at' => Carbon::parse($actualEnd),
                        'duration' => $duration && $duration !== 'P0D' ? $duration : null,
                        'embeddable' => (bool) ($item->status->embeddable ?? true),
                        'checked_at' => $now,
                    ]
                );
            } else {
                // Bežné video alebo zrušený ohlásený prenos bez vysielania.
                LiveBroadcast::where('video_id', $id)->delete();
            }
        }

        // Upratať veľmi staré záznamy.
        LiveBroadcast::where('status', LiveBroadcast::STATUS_COMPLETED)
            ->where('starts_at', '<', $now->copy()->subDays(self::PRUNE_DAYS))
            ->delete();

        Cache::put(self::KEY, [
            'checked_at' => $now->timestamp,
            // Pamätajú sa len videá, ktoré sa ešte môžu objaviť v zozname.
            'finished' => array_map('strval', array_keys(array_intersect_key($finished, $candidates))),
        ], $now->copy()->addDays(2));

        return LiveBroadcast::where('status', LiveBroadcast::STATUS_LIVE)
            ->whereIn('canal_id', $activeCanalIds)
            ->count();
    }

    private function isStale(): bool
    {
        $state = Cache::get(self::KEY, []);

        return ($state['checked_at'] ?? 0) < now()->subMinutes(self::STALE_MINUTES)->timestamp;
    }

    /**
     * @param  array<int, string>  $channels  kanál portálu => ID YouTube kanála
     * @return array<int, string[]>
     */
    private function recentVideoIds(array $channels): array
    {
        if ($channels === []) {
            return [];
        }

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

    /**
     * Záložka Živé (UULV…) pre každý aktívny kanál. Kanály bez živých vysielaní
     * (404 playlistNotFound) sa nacachujú na týždeň, aby nemíňali kvótu.
     *
     * @param  array<int, string>  $channels  kanál portálu => ID YouTube kanála
     * @return array<int, string[]>
     */
    private function livePlaylistVideoIds(array $channels): array
    {
        $result = [];

        foreach ($channels as $canalId => $channelId) {
            $noLiveKey = 'youtube:no-uulv:' . $canalId;
            if (Cache::has($noLiveKey)) {
                continue;
            }

            try {
                $items = $this->api->playlistItems(
                    YoutubeApi::livePlaylistId($channelId),
                    null,
                    self::ARCHIVE_PER_CHANNEL
                )->items;
                $result[$canalId] = array_values(array_filter(array_map([VideoId::class, 'from'], $items)));
            } catch (YoutubeApiException $e) {
                if ($e->stopsRun()) {
                    throw $e;
                }
                if ($e->is('playlistNotFound')) {
                    Cache::put($noLiveKey, true, now()->addDays(7));
                }
            }
        }

        return $result;
    }
}
