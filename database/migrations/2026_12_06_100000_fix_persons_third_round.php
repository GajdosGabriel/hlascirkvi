<?php

use App\Models\Person;
use App\Services\Persons\PersonMerger;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Tretie upratanie osôb po kontrole importu.
 *
 * 1. „Miroslav Tóth" je ten istý človek ako „Miro Tóth" (domáca podoba mena).
 * 2. „sestra Emmanuel Maillard": oslovenie patrí do prefixu, nie do mena.
 */
return new class extends Migration
{
    public function up(): void
    {
        $from = $this->find('Miroslav Tóth');
        $into = $this->find('Miro Tóth');
        if ($from && $into) {
            app(PersonMerger::class)->merge($from, $into);
        }

        $sister = $this->find('sestra Emmanuel Maillard');
        $name = 'Emmanuel Maillard';
        if ($sister && ! $this->find($name)) {
            $slug = Str::slug($name);
            if (DB::table('persons')->where('slug', $slug)->exists()) {
                $slug .= '-'.$sister->id;
            }
            $sister->forceFill([
                'prefix' => 'sestra', 'name' => $name,
                'normalized_name' => Person::normalize($name), 'slug' => $slug,
            ])->save();
            // Pôvodné meno s oslovením ostáva ako iná podoba, alias zhodný s menom je zbytočný.
            DB::table('person_aliases')->where('person_id', $sister->id)
                ->where('normalized_name', Person::normalize($name))->delete();
        }
    }

    public function down(): void {}

    private function find(string $name): ?Person
    {
        // Kolácia nerozlišuje diakritiku, meno sa preto porovná presne.
        return Person::where('normalized_name', Person::normalize($name))->get()
            ->first(fn (Person $person) => $person->name === $name);
    }
};
