<?php

use App\Models\Person;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Štvrté upratanie osôb: „brat Filip" má oslovenie v mene, patrí do prefixu.
 */
return new class extends Migration
{
    public function up(): void
    {
        $person = Person::where('normalized_name', Person::normalize('brat Filip'))->get()
            ->first(fn (Person $p) => $p->name === 'brat Filip');
        if (! $person || Person::where('normalized_name', Person::normalize('Filip'))->where('id', '!=', $person->id)->exists()) {
            return;
        }

        $slug = DB::table('persons')->where('slug', 'filip')->where('id', '!=', $person->id)->exists()
            ? 'filip-'.$person->id : 'filip';
        $person->forceFill([
            'prefix' => 'brat', 'name' => 'Filip',
            'normalized_name' => Person::normalize('Filip'), 'slug' => $slug,
        ])->save();
        DB::table('person_aliases')->where('person_id', $person->id)
            ->where('normalized_name', Person::normalize('Filip'))->delete();
    }

    public function down(): void {}
};
