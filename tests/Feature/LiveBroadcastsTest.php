<?php

namespace Tests\Feature;

use App\Models\Canal;
use App\Services\Youtube\LiveBroadcasts;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\Support\FakesYoutube;
use Tests\TestCase;

class LiveBroadcastsTest extends TestCase
{
    use RefreshDatabase, FakesYoutube;

    private function fake(array $statuses, bool $feedWorks = true): void
    {
        config(['youtube.key' => 'test']);

        $videos = [];
        foreach ($statuses as $id => $status) {
            $videos[$id] = $this->videoResource($id, [
                'snippet' => ['liveBroadcastContent' => $status],
                'liveStreamingDetails' => ['scheduledStartTime' => now()->addDay()->toIso8601String()],
            ]);
        }

        $xml = implode('', array_map(fn ($id) => "<yt:videoId>{$id}</yt:videoId>", array_keys($statuses)));

        $this->fakeYoutube([
            '/feeds/videos.xml' => fn () => Http::response($xml, $feedWorks ? 200 : 404),
            'playlistItems' => $this->playlistPage(array_keys($statuses)),
            'videos' => $this->videosFrom($videos),
        ]);
    }

    private function canal(): Canal
    {
        return Canal::factory()->create(['youtube_channel' => 'UC' . str_repeat('a', 22)]);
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
