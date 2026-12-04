<?php

use App\Models\Post;
use App\Services\Persons\CanalPersonSync;
use App\Services\Persons\PersonDetector;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Zmaže staršie väzby, ktoré vznikli len z mena v štábe („Kamera, strih: …",
 * „Foto: …"). Speváci a hudobníci („Pieseň:", „Hudba:") ostávajú — vo videu
 * ich počuť. Väzba ostane aj vtedy, keď je meno v názve alebo inde v popise.
 */
return new class extends Migration
{
    private const CREW = '~^\W*(?:kamera|strih|střih|zvuk|foto|fotografie|fotky)\b[^:]{0,40}:~iu';

    public function up(): void
    {
        $detector = app(PersonDetector::class);
        $delete = [];

        Post::query()
            ->without(['favorites', 'images', 'canal'])
            ->whereExists(fn ($q) => $q->from('person_post')->whereColumn('person_post.post_id', 'posts.id')->where('source', 'description'))
            ->select(['id', 'title', 'body'])
            ->chunkById(500, function ($posts) use ($detector, &$delete) {
                foreach ($posts as $post) {
                    [$crew, $rest] = $this->split((string) $post->body);
                    if ($crew === []) {
                        continue;
                    }
                    $only = array_diff(
                        $detector->match(implode("\n", $crew)),
                        $detector->match((string) $post->title),
                        // Po jednom riadku, aby sa nespojili slová susedných riadkov.
                        ...array_map(fn ($part) => $detector->match($part), $rest),
                    );
                    if ($only === []) {
                        continue;
                    }
                    array_push($delete, ...DB::table('person_post')->where('post_id', $post->id)
                        ->where('source', 'description')->whereIn('person_id', $only)->pluck('id')->all());
                }
            });

        $persons = DB::table('person_post')->whereIn('id', $delete)->distinct()->pluck('person_id');
        foreach (array_chunk($delete, 500) as $ids) {
            DB::table('person_post')->whereIn('id', $ids)->delete();
        }

        // Osoby, ktoré tým prišli o všetky videá: neoverené a bez vlastného
        // kanála. Členovia štábu by ostali ako prázdne profily.
        $empty = DB::table('persons')->whereIn('id', $persons)->whereNull('verified_at')->whereNull('canal_id')
            ->whereNotExists(fn ($q) => $q->from('person_post')->whereColumn('person_post.person_id', 'persons.id'))
            ->pluck('id');
        DB::table('person_aliases')->whereIn('person_id', $empty)->delete();
        DB::table('canal_person')->whereIn('person_id', $empty)->delete();
        DB::table('persons')->whereIn('id', $empty)->delete();

        app(CanalPersonSync::class)->rebuild();
    }

    public function down(): void {}

    /**
     * Riadky popisu rozdelené aj na lomkách a zvislých čiarach („Hudba: A / Strih: B").
     *
     * @return array{0: array<int, string>, 1: array<int, string>} štáb a zvyšok
     */
    private function split(string $body): array
    {
        $text = html_entity_decode(strip_tags(str_replace(['<br>', '<br/>', '<br />', '</p>'], "\n", $body)), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $text = \Normalizer::normalize($text, \Normalizer::FORM_KC) ?: $text;

        $crew = $rest = [];
        foreach (preg_split('~\R+|\s[/|]\s~u', $text) as $part) {
            if (($part = trim($part)) === '') {
                continue;
            }
            if (preg_match(self::CREW, $part)) {
                $crew[] = $part;
            } else {
                $rest[] = $part;
            }
        }

        return [$crew, $rest];
    }
};
