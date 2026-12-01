<?php

use App\Models\Post;
use App\Services\Persons\CanalPersonSync;
use App\Services\Persons\PersonDetector;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Log;

/**
 * Rečníci z časových značiek („01:11 - Meno Priezvisko - svedectvo") sa
 * doplnia aj k starším videám — doteraz ich pravidlá nechali tak, keď video
 * už malo inú osobu.
 */
return new class extends Migration
{
    public function up(): void
    {
        $detector = app(PersonDetector::class);
        $added = [];

        Post::query()
            ->without(['favorites', 'images', 'canal'])
            ->where(fn ($q) => $q->where('body', 'like', '%svedectvo%')->orWhere('body', 'like', '%svědectví%')
                ->orWhere('body', 'like', '%kázanie%')->orWhere('body', 'like', '%kázání%'))
            ->select(['id', 'canal_id', 'title', 'body'])
            ->chunkById(500, function ($posts) use ($detector, &$added) {
                foreach ($posts as $post) {
                    if ($ids = $detector->addTimestampSpeakers($post)) {
                        $added[$post->id] = $ids;
                    }
                }
            });

        if ($added !== []) {
            Log::info('Osoby: rečníci doplnení z časových značiek.', ['post_person_ids' => $added]);
            app(CanalPersonSync::class)->rebuild();
        }
    }

    public function down(): void {}
};
