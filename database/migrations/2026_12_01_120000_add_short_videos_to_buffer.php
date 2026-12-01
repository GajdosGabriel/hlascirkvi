<?php

use App\Casts\VideoDuration;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Krátke videá majú v bufferi vlastný front (App\Services\Buffer). Trvanie
 * v `video_duration` je text vo formáte ISO 8601, podľa ktorého sa filtrovať
 * nedá — preto popri ňom pribúda počet sekúnd.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('posts', 'video_seconds')) {
            Schema::table('posts', function (Blueprint $table) {
                $table->unsignedInteger('video_seconds')->nullable()->after('video_duration');
                // Pás na titulke a front krátkych videí vyberajú pár stoviek
                // riadkov z desaťtisícov.
                $table->index(['video_seconds', 'created_at'], 'posts_seconds_created_index');
            });
        }

        if (! Schema::hasColumn('buffer_publications', 'is_short')) {
            Schema::table('buffer_publications', function (Blueprint $table) {
                $table->boolean('is_short')->default(false)->after('archive');
            });
        }

        // Po dávkach a jedným UPDATE na dávku — dopyt na každé trvanie zvlášť
        // prechádzal zakaždým celú tabuľku. Query builder nemení `updated_at`.
        DB::table('posts')->whereNotNull('video_duration')->select('id', 'video_duration')
            ->chunkById(2000, function ($posts) {
                $cases = $posts
                    ->mapWithKeys(fn ($post) => [$post->id => VideoDuration::seconds($post->video_duration)])
                    ->filter()
                    ->map(fn (int $seconds, int $id) => 'when ' . $id . ' then ' . $seconds);

                if ($cases->isNotEmpty()) {
                    DB::table('posts')->whereIn('id', $cases->keys()->all())
                        ->update(['video_seconds' => DB::raw('case id ' . $cases->implode(' ') . ' end')]);
                }
            });

        // Krátke videá, ktoré už vyšli, sa nesmú rátať do kvóty dlhých.
        DB::table('buffer_publications')
            ->whereIn('post_id', DB::table('posts')
                ->whereBetween('video_seconds', [1, (int) config('buffer.shorts.max_seconds')])
                ->select('id'))
            ->update(['is_short' => true]);
    }

    public function down(): void
    {
        Schema::table('posts', function (Blueprint $table) {
            $table->dropIndex('posts_seconds_created_index');
            $table->dropColumn('video_seconds');
        });
        Schema::table('buffer_publications', fn (Blueprint $table) => $table->dropColumn('is_short'));
    }
};
