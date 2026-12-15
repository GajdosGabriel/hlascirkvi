<?php

use App\Support\TitleNormalizer;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

return new class extends Migration
{
    /**
     * Videá (najmä YouTube Shorts), ktorých pôvodný titulok tvorili len
     * hashtagy alebo emoji, sa uložili s prázdnym titulkom a prázdnym slugom;
     * titulky v matematických ozdobných znakoch ostali bez slugu.
     */
    public function up(): void
    {
        $canals = DB::table('canals')->pluck('title', 'id');

        DB::table('posts')
            ->select('id', 'canal_id', 'title', 'slug', 'youtube_published_at', 'published_at', 'created_at')
            ->where(function ($q) {
                $q->whereNull('title')
                    ->orWhere('title', '')
                    ->orWhereNull('slug')
                    ->orWhere('slug', '');
            })
            ->orderBy('id')
            ->chunkById(500, function ($posts) use ($canals) {
                foreach ($posts as $post) {
                    $title = TitleNormalizer::clean((string) $post->title);

                    if ($title === '' || Str::slug($title) === '') {
                        $date = $post->youtube_published_at ?? $post->published_at ?? $post->created_at;
                        $title = TitleNormalizer::fallback((string) ($canals[$post->canal_id] ?? ''), $date);
                    }

                    $slug = Str::slug($title);

                    if ($title === $post->title && $slug === $post->slug) {
                        continue;
                    }

                    DB::table('posts')->where('id', $post->id)->update([
                        'title' => $title,
                        'slug' => $slug,
                    ]);
                }
            });
    }

    public function down(): void
    {
        // Forward-only: pôvodné prázdne titulky sa neobnovujú.
    }
};
