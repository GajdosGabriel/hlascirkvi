<?php

namespace Tests\Feature;

use App\Models\Canal;
use App\Models\LiveBroadcast;
use App\Services\Youtube\LiveBroadcasts;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\Support\FakesYoutube;
use Tests\TestCase;

class LiveBroadcastsTest extends TestCase
{
    use RefreshDatabase, FakesYoutube;

    private function fake(array $statuses, bool $feedWorks = true, array $overrides = []): void
    {
        config(['youtube.key' => 'test']);

        $videos = [];
        foreach ($statuses as $id => $status) {
            $videos[$id] = $this->videoResource($id, array_replace_recursive([
                'snippet' => ['liveBroadcastContent' => $status],
                'liveStreamingDetails' => ['scheduledStartTime' => now()->addDay()->toIso8601String()],
            ], $overrides[$id] ?? []));
        }

        $xml = implode('', array_map(fn ($id) => "<yt:videoId>{$id}</yt:videoId>", array_keys($statuses)));

        $this->fakeYoutube([
            '/feeds/videos.xml' => fn () => Http::response($xml, $feedWorks ? 200 : 404),
            'playlistItems' => $this->playlistPage(array_keys($statuses)),
            'videos' => $this->videosFrom($videos),
        ]);
    }

    private function canal(array $attributes = []): Canal
    {
        return Canal::factory()->create(array_merge([
            'youtube_channel' => 'UC' . str_repeat('a', 22),
        ], $attributes));
    }

    public function test_page_lists_live_and_upcoming_and_home_shows_count(): void
    {
        $this->canal();
        $this->fake(['liveAAAAAAA' => 'live', 'soonAAAAAAA' => 'upcoming', 'doneAAAAAAA' => 'none']);

        $this->artisan('youtube:live')->assertSuccessful();

        $this->get('/online-prenosy')->assertOk()
            ->assertSee('Video liveAAAAAAA')
            ->assertSee('Video soonAAAAAAA')
            ->assertDontSee('Video doneAAAAAAA');
        $this->get('/')->assertOk()->assertSee('práve vysiela: 1');

        // Skončené video sa druhýkrát nepýta.
        $this->artisan('youtube:live')->assertSuccessful();
        $this->assertStringNotContainsString('doneAAAAAAA', urldecode($this->youtubeRequests('videos')->last()->url()));
    }

    public function test_completed_live_broadcast_appears_in_recent_and_regular_upload_does_not(): void
    {
        $canal = $this->canal(['title' => 'Zbor Test']);

        $this->fake(
            ['pastAAAAAAA' => 'none', 'shortAAAAAA' => 'none'],
            true,
            [
                'pastAAAAAAA' => [
                    'contentDetails' => ['duration' => 'PT1H25M10S'],
                    'liveStreamingDetails' => [
                        'actualStartTime' => now()->subDay()->toIso8601String(),
                        'actualEndTime' => now()->subDay()->addHour()->toIso8601String(),
                    ],
                ],
                'shortAAAAAA' => [
                    'contentDetails' => ['duration' => 'PT45S'],
                    'liveStreamingDetails' => [],
                ],
            ]
        );

        $this->artisan('youtube:live')->assertSuccessful();

        $this->assertDatabaseHas('live_broadcasts', [
            'video_id' => 'pastAAAAAAA',
            'status' => LiveBroadcast::STATUS_COMPLETED,
            'duration' => 'PT1H25M10S',
        ]);
        $this->assertDatabaseMissing('live_broadcasts', ['video_id' => 'shortAAAAAA']);

        $this->get('/online-prenosy')->assertOk()
            ->assertSee('Video pastAAAAAAA')
            ->assertSee('1 h 25 min')
            ->assertDontSee('Video shortAAAAAA');

        $this->get('/online-prenosy?spolocenstvo=' . $canal->id)->assertOk()
            ->assertSee('Video pastAAAAAAA')
            ->assertSee('Posledný živý prenos');
    }

    public function test_archive_sync_reads_uulv_playlist_and_caches_missing_uulv(): void
    {
        config(['youtube.key' => 'test']);

        $withLive = $this->canal(['youtube_channel' => 'UC' . str_repeat('a', 22)]);
        $withoutLive = $this->canal(['youtube_channel' => 'UC' . str_repeat('b', 22)]);

        $this->fakeYoutube([
            '/feeds/videos.xml' => fn () => Http::response('', 200),
            'playlistItems' => function (array $query) {
                if (($query['playlistId'] ?? '') === 'UULV' . str_repeat('b', 22)) {
                    return Http::response([
                        'error' => ['errors' => [['reason' => 'playlistNotFound']], 'message' => 'Not found'],
                    ], 404);
                }

                return Http::response([
                    'items' => [['contentDetails' => ['videoId' => 'archAAAAAAA']]],
                ], 200);
            },
            'videos' => $this->videosFrom([
                'archAAAAAAA' => $this->videoResource('archAAAAAAA', [
                    'snippet' => ['liveBroadcastContent' => 'none'],
                    'contentDetails' => ['duration' => 'PT52M0S'],
                    'liveStreamingDetails' => [
                        'actualStartTime' => now()->subDays(2)->toIso8601String(),
                        'actualEndTime' => now()->subDays(2)->addMinutes(52)->toIso8601String(),
                    ],
                ]),
            ]),
        ]);

        $this->artisan('youtube:live --archive')->assertSuccessful();

        $this->assertDatabaseHas('live_broadcasts', [
            'canal_id' => $withLive->id,
            'video_id' => 'archAAAAAAA',
            'status' => LiveBroadcast::STATUS_COMPLETED,
        ]);
        $this->assertTrue(cache()->has('youtube:no-uulv:' . $withoutLive->id));
    }

    public function test_playlist_replaces_failed_feed(): void
    {
        $this->canal();
        $this->fake(['liveAAAAAAA' => 'live'], false);

        $this->assertSame(1, app(LiveBroadcasts::class)->refresh());
    }

    public function test_old_result_is_not_shown(): void
    {
        $this->canal();
        $this->fake(['liveAAAAAAA' => 'live']);
        app(LiveBroadcasts::class)->refresh();

        $this->travel(1)->hours();

        $this->assertCount(0, app(LiveBroadcasts::class)->live());
    }
}
