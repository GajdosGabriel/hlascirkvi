<?php

namespace Tests\Feature;

use App\Models\BufferPublication;
use App\Models\Canal;
use App\Models\Post;
use App\Services\Buffer;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class BufferShortsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config(['buffer.shorts.times' => ['11:45', '17:45'], 'buffer.shorts.per_batch' => 4,
            'buffer.shorts.archive_per_batch' => 1, 'buffer.shorts.max_per_canal' => 2, 'buffer.shorts.max_seconds' => 120]);
        $this->travelTo(CarbonImmutable::parse('2026-12-01 09:00'));
    }

    public function test_seconds_follow_the_duration(): void
    {
        $post = Post::factory()->create(['video_duration' => 'PT1M5S']);
        $this->assertSame(65, (int) $post->fresh()->video_seconds);

        $post->update(['video_duration' => 'PT1H2M']);
        $this->assertSame(3720, (int) $post->fresh()->video_seconds);

        $this->assertNull(Post::factory()->create(['video_duration' => 'P0D'])->fresh()->video_seconds);
    }

    public function test_short_videos_stay_out_of_the_main_queue(): void
    {
        $short = $this->waiting('PT30S');
        $long = $this->waiting('PT30M');
        $unknown = $this->waiting(null);
        $buffer = app(Buffer::class);

        $this->assertSame(2, $buffer->status()['waiting']);
        $this->assertSame(1, $buffer->shortsStatus()['waiting']);

        $first = $buffer->handler(true);
        $second = $buffer->handler(true);

        $this->assertEqualsCanonicalizing([$long->id, $unknown->id], [$first->id, $second->id]);
        $this->assertNull($buffer->handler(true));
        $this->assertNull($short->fresh()->published_at);
    }

    public function test_batch_goes_out_once_at_each_time_and_does_not_count_into_the_quota(): void
    {
        foreach (range(1, 6) as $i) {
            $this->waiting('PT40S');
        }
        $buffer = app(Buffer::class);

        $this->assertCount(0, $buffer->shorts());

        $this->travelTo(CarbonImmutable::parse('2026-12-01 11:47'));
        $this->assertCount(4, $buffer->shorts());
        $this->assertCount(0, $buffer->shorts());
        $this->assertSame(0, $buffer->status()['done_today']);
        $this->assertSame(4, $buffer->shortsStatus()['done_today']);
        $this->assertSame('17:45', $buffer->shortsStatus()['next_slot']->format('H:i'));

        $this->travelTo(CarbonImmutable::parse('2026-12-01 17:50'));
        $this->assertCount(2, $buffer->shorts());
        $this->assertSame(6, BufferPublication::where('is_short', true)->count());
        $this->assertNull($buffer->shortsStatus()['next_slot']);
    }

    public function test_batch_mixes_canals_and_takes_a_piece_of_the_archive(): void
    {
        $loud = Canal::factory()->create();
        foreach (range(1, 5) as $i) {
            $this->waiting('PT40S', ['canal_id' => $loud->id, 'created_at' => now()->subDays(2)]);
        }
        $other = $this->waiting('PT50S');
        $old = $this->waiting('PT50S', ['created_at' => now()->subDays(200)]);

        $published = app(Buffer::class)->shorts(true);

        $this->assertCount(4, $published);
        $this->assertSame(2, $published->where('canal_id', $loud->id)->count());
        $this->assertTrue($published->contains('id', $other->id));
        $this->assertTrue($published->contains('id', $old->id));
        $this->assertTrue((bool) BufferPublication::where('post_id', $old->id)->value('archive'));
    }

    public function test_homepage_shows_short_videos_in_their_own_row(): void
    {
        $short = Post::factory()->create(['title' => 'Kratučká upútavka', 'video_id' => 'short000001', 'video_duration' => 'PT20S']);
        $long = Post::factory()->create(['title' => 'Celá nedeľná kázeň', 'video_id' => 'long0000001', 'video_duration' => 'PT40M']);

        $response = $this->get('/')->assertOk()->assertSee('Krátke videá');
        $this->assertSame([$long->id], $response->viewData('posts')->pluck('id')->all());
        $this->assertSame([$short->id], $response->viewData('shorts')->pluck('id')->all());

        // Hľadanie ukáže krátke videá vo výsledkoch, bez pásu.
        $response = $this->get('/?search=upútavka')->assertOk()->assertDontSee('Krátke videá');
        $this->assertSame([$short->id], $response->viewData('posts')->pluck('id')->all());
    }

    private function waiting(?string $duration, array $attributes = []): Post
    {
        $post = Post::factory()->unpublished()->create(['video_duration' => $duration]);

        if ($attributes) {
            $post->forceFill($attributes)->save();
        }

        return $post;
    }
}
