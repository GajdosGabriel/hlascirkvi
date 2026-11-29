<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Prázdne kanály „Návštevník“ (bývalé masky účtov bez mena) idú do koša —
 * účet bez mena kanál nemá, kým ho nepotrebuje. Kanál s obsahom ostáva.
 * Väzba na správcu sa nemaže, takže kanál sa dá obnoviť.
 */
return new class extends Migration
{
    public function up(): void
    {
        $ids = DB::table('canals')
            ->whereNull('deleted_at')
            ->where('title', 'like', 'Návštevník%')
            ->get(['id', 'title'])
            ->filter(fn ($canal) => preg_match('/^Návštevník( \(\d+\))?$/u', $canal->title) === 1)
            ->filter(fn ($canal) => ! collect(['posts', 'prayers', 'seminars'])
                ->contains(fn ($table) => DB::table($table)->where('canal_id', $canal->id)->exists()))
            ->pluck('id');

        DB::table('canals')->whereIn('id', $ids)->update(['deleted_at' => now()]);

        // Zmazaný kanál nesmie ostať nikomu ako aktívny.
        foreach (DB::table('users')->whereIn('canal_id', $ids)->pluck('id') as $userId) {
            $other = DB::table('canal_user')
                ->join('canals', 'canals.id', '=', 'canal_user.canal_id')
                ->where('canal_user.user_id', $userId)
                ->whereNull('canals.deleted_at')
                ->min('canals.id');

            DB::table('users')->where('id', $userId)->update(['canal_id' => $other]);
        }
    }

    public function down(): void
    {
        //
    }
};
