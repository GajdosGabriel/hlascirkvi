<?php

use App\Models\Person;
use App\Models\Post;
use App\Services\Persons\CanalPersonSync;
use App\Services\Persons\PersonDetector;
use App\Services\Persons\PersonMerger;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Upratanie osôb z úvodného naplnenia.
 *
 * 1. Priezviská odrezané zo skloňovaného tvaru („Martin Jara" je Jarábek) —
 *    pri voľnom porovnávaní zbierali videá iných ľudí.
 * 2. Duplicity: preklep, domáca alebo česká podoba mena tej istej osoby.
 * 3. Videá od spustenia rozpoznávania, ktoré osobu nemajú, znova prejdú
 *    pravidlami (bez AI) — napríklad popis tvorený len menom kazateľa.
 */
return new class extends Migration
{
    /** Zlúčiť [duplicita, cieľ, ponechať meno duplicity ako inú podobu]. */
    private const MERGE = [
        ['Pavol Huda', 'Pavol Hudák', false],
        ['Martin Jara', 'Martin Jarábek', false],
        ['Eduard Fil', 'Eduard Filo', false],
        ['Jan Berko', 'Jan Berka', false],
        ['Janka Zibalová', 'Jana Zibalová', true],
        ['Pavol Helan', 'Pavel Helan', true],
        ['Petr Bihari', 'Peter Bihari', true],
        ['Roman Hawran Lacho', 'Roman Lacho', true],
        ['Jozef Jogo Mikloško', 'Jozef Mikloško', true],
    ];

    /** Opraviť meno: zlé => [krstné meno, priezvisko]. */
    private const RENAME = [
        'Ladislav Vra' => ['Ladislav', 'Vrábel'],
        'Víť Dud' => ['Víťa', 'Duda'],
        'Jan Camar' => ['Jana', 'Camara'],
        'Robert Fic' => ['Robert', 'Fico'],
        'Martin Polohov' => ['Martina', 'Polohová'],
    ];

    public function up(): void
    {
        foreach (self::MERGE as [$fromName, $intoName, $keepAlias]) {
            $from = $this->find($fromName);
            $into = $this->find($intoName);
            if (! $from || ! $into) {
                continue;
            }
            app(PersonMerger::class)->merge($from, $into);
            if (! $keepAlias) {
                DB::table('person_aliases')->where('person_id', $into->id)
                    ->where('normalized_name', Person::normalize($fromName))->delete();
            }
        }

        foreach (self::RENAME as $old => [$first, $last]) {
            $person = $this->find($old);
            $name = "{$first} {$last}";
            if (! $person || $this->find($name)) {
                continue;
            }
            $slug = Str::slug($name);
            if (DB::table('persons')->where('slug', $slug)->exists()) {
                $slug .= '-'.$person->id;
            }
            $person->forceFill([
                'first_name' => $first, 'last_name' => $last, 'name' => $name,
                'normalized_name' => Person::normalize($name), 'slug' => $slug,
            ])->save();
            DB::table('person_aliases')->where('person_id', $person->id)
                ->where('normalized_name', Person::normalize($name))->delete();
        }

        // Zavraždený novinár vo videách nevystupuje, len sa o ňom hovorí.
        if ($kuciak = $this->find('Ján Kuciako')) {
            DB::table('person_post')->where('person_id', $kuciak->id)->delete();
            DB::table('person_aliases')->where('person_id', $kuciak->id)->delete();
            DB::table('canal_person')->where('person_id', $kuciak->id)->delete();
            $kuciak->forceDelete();
        }

        // „Jozefa Havrilčáka" nie je Jozef Havrila.
        if ($havrila = $this->find('Jozef Havrila')) {
            DB::table('person_post')->where('person_id', $havrila->id)
                ->whereIn('post_id', DB::table('posts')->select('id')->where('title', 'like', '%Havrilčák%'))
                ->delete();
        }

        $detector = app(PersonDetector::class);
        Post::query()
            ->without(['favorites', 'images', 'canal'])
            ->where('created_at', '>=', '2026-11-19')
            ->whereNotNull('persons_checked_at')
            ->whereNotExists(fn ($q) => $q->from('person_post')->whereColumn('person_post.post_id', 'posts.id'))
            ->select(['id', 'canal_id', 'title', 'body'])
            ->chunkById(500, fn ($posts) => $posts->each(fn (Post $post) => $detector->detect($post, false)));

        app(CanalPersonSync::class)->rebuild();
    }

    public function down(): void {}

    private function find(string $name): ?Person
    {
        // Kolácia nerozlišuje diakritiku, meno sa preto porovná presne.
        return Person::where('normalized_name', Person::normalize($name))->get()
            ->first(fn (Person $person) => $person->name === $name);
    }
};
