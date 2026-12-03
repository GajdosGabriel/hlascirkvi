<?php

use App\Models\Person;
use App\Models\Post;
use App\Services\Persons\CanalPersonSync;
use App\Services\Persons\PersonDetector;
use App\Services\Persons\PersonMerger;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Druhé upratanie osôb.
 *
 * 1. Duplicity: skrátené meno, preklep, priezvisko po vydaji, množné číslo
 *    („Steinerovci") a skloňovaný tvar („Petra Janků" je Peter).
 * 2. Cudzia iná podoba mena: „Peter Maca" nie je Peter Macho.
 * 3. Osoby, o ktorých sa vo videách len hovorí.
 * 4. Videá, kde je meno v páde s vypadnutou samohláskou („Petrom Rusnákom").
 */
return new class extends Migration
{
    /** Zlúčiť [duplicita, cieľ]; meno duplicity ostane ako iná podoba. */
    private const MERGE = [
        ['Siegfried Tomazsewski', 'Siegfried Tomaszewski'],
        ['Ben Kroeske', 'Benjamin Kroeske'],
        ['Ivo Petro', 'Ivan Petro'],
        ['Ľubica Steinerovci', 'Ľubica Steinerová'],
        ['Michaela Ravasz', 'Michaela Ravasz-Pogányová'],
        ['Jana Velebírová', 'Jana Velebírová-Hudáková'],
        ['Danka Gabovič', 'Daniela Gabovičová'],
        ['Petra Janků', 'Peter Janků'],
    ];

    /** Zavraždený parašutista a pápež: vo videách sa o nich len hovorí. */
    private const REMOVE = ['Jan Kubiš', 'Lev XIV'];

    private const SHORTENED = ['Peter', 'Pavol', 'Pavel', 'Marek', 'Karel', 'Alexander', 'Silvester'];

    public function up(): void
    {
        if ($macho = $this->find('Peter Macho')) {
            DB::table('person_aliases')->where('person_id', $macho->id)
                ->where('normalized_name', 'peter maca')->delete();
        }

        foreach (self::MERGE as [$fromName, $intoName]) {
            $from = $this->find($fromName);
            $into = $this->find($intoName);
            if ($from && $into) {
                app(PersonMerger::class)->merge($from, $into);
            }
        }

        if ($daniela = $this->find('Daniela Gabovičová')) {
            DB::table('person_aliases')->insertOrIgnore([
                'person_id' => $daniela->id, 'name' => 'Daniela Gabovič',
                'normalized_name' => 'daniela gabovic', 'created_at' => now(), 'updated_at' => now(),
            ]);
        }

        foreach (self::REMOVE as $name) {
            if (! $person = $this->find($name)) {
                continue;
            }
            DB::table('person_post')->where('person_id', $person->id)->delete();
            DB::table('person_aliases')->where('person_id', $person->id)->delete();
            DB::table('canal_person')->where('person_id', $person->id)->delete();
            $person->forceDelete();
        }

        $this->linkShortenedForms();

        app(CanalPersonSync::class)->rebuild();
    }

    public function down(): void {}

    /** Doplní väzby podľa názvu osobám, ktorým doterajšie vzory pád nenašli. */
    private function linkShortenedForms(): void
    {
        $detector = app(PersonDetector::class);
        $ids = Person::whereIn('first_name', self::SHORTENED)->pluck('id')->flip();
        $now = now();

        Post::query()
            ->without(['favorites', 'images', 'canal'])
            ->whereNotNull('persons_checked_at')
            ->where(function ($query) {
                foreach (['Petr', 'Pavl', 'Mark', 'Karl', 'Alexandr', 'Silvestr'] as $stem) {
                    $query->orWhere('title', 'like', "%{$stem}%");
                }
            })
            ->select(['id', 'title'])
            ->chunkById(1000, function ($posts) use ($detector, $ids, $now) {
                $rows = [];
                foreach ($posts as $post) {
                    foreach ($detector->match((string) $post->title) as $id) {
                        if ($ids->has($id)) {
                            $rows[] = ['person_id' => $id, 'post_id' => $post->id, 'source' => 'title',
                                'matched_text' => null, 'confidence' => PersonDetector::CONFIDENCE['title'],
                                'created_at' => $now, 'updated_at' => $now];
                        }
                    }
                }
                if ($rows !== []) {
                    DB::table('person_post')->insertOrIgnore($rows);
                }
            });
    }

    private function find(string $name): ?Person
    {
        // Kolácia nerozlišuje diakritiku, meno sa preto porovná presne.
        return Person::where('normalized_name', Person::normalize($name))->get()
            ->first(fn (Person $person) => $person->name === $name);
    }
};
