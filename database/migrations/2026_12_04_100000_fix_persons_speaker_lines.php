<?php

use App\Models\Person;
use App\Models\PersonAlias;
use App\Models\Post;
use App\Services\Persons\CanalPersonSync;
use App\Services\Persons\PersonDetector;
use App\Services\Persons\PersonMerger;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Tretie upratanie osôb.
 *
 * 1. „Osoby" v množnom čísle: manželia a rodiny. Autori piesní sa mažú,
 *    ostatné sa premenujú alebo zlúčia s jednotlivcom.
 * 2. Rečníci z riadkov „Káže: …" a „rečník: …", ktoré sa pri opakovaní pod
 *    videami kanála zahadzovali alebo sa pri starých videách nečítali.
 */
return new class extends Migration
{
    /** Len v riadku „Pieseň: …", vo videu nehovoria. */
    private const REMOVE = ['Anna Gálovci', 'Roman Dovalovci'];

    /** [doterajšie meno, krstné meno, priezvisko] */
    private const RENAME = [
        ['Ján Horniakovci', 'Ján', 'Horniak'],
        ['Veronika Ridzoňovci', 'Veronika', 'Ridzoňová'],
    ];

    public function up(): void
    {
        foreach (self::REMOVE as $name) {
            if (! $person = $this->find($name)) {
                continue;
            }
            DB::table('person_post')->where('person_id', $person->id)->delete();
            DB::table('person_aliases')->where('person_id', $person->id)->delete();
            DB::table('canal_person')->where('person_id', $person->id)->delete();
            $person->forceDelete();
        }

        foreach (self::RENAME as [$old, $first, $last]) {
            $name = "{$first} {$last}";
            if (! ($person = $this->find($old)) || $this->find($name)) {
                continue;
            }
            $person->forceFill([
                'first_name' => $first, 'last_name' => $last, 'name' => $name,
                'normalized_name' => Person::normalize($name), 'slug' => Str::slug($name),
            ])->save();
            PersonAlias::firstOrCreate(
                ['person_id' => $person->id, 'normalized_name' => Person::normalize($old)],
                ['name' => $old],
            );
        }

        if (($from = $this->find('Michal Steinerovci')) && ($into = $this->find('Michal Steiner'))) {
            app(PersonMerger::class)->merge($from, $into);
        }

        $this->linkLabeledSpeakers();

        app(CanalPersonSync::class)->rebuild();
    }

    public function down(): void {}

    private function linkLabeledSpeakers(): void
    {
        $detector = app(PersonDetector::class);

        Post::query()
            ->without(['favorites', 'images', 'canal'])
            ->whereNotNull('persons_checked_at')
            ->where(function ($query) {
                foreach (['áže', 'ázal', 'ázeň', 'ázán', 'azate', 'ečník', 'host', 'hosť', 'slúži', 'slouží'] as $label) {
                    $query->orWhere('body', 'like', "%{$label}%:%");
                }
            })
            ->select(['id', 'canal_id', 'title', 'body'])
            ->chunkById(500, function ($posts) use ($detector) {
                foreach ($posts as $post) {
                    $detector->addLabeledSpeakers($post);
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
