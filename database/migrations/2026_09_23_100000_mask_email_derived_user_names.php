<?php

use Illuminate\Database\Migrations\Migration;

/**
 * Nahrádzala mená odvodené z e-mailu maskovaným tvarom. Maskovanie je zrušené
 * (viď 2026_11_29_100000_replace_masked_names); migrácia ostáva prázdna, lebo
 * na produkcii už prebehla a na čistej inštalácii nemá čo meniť.
 */
return new class extends Migration
{
    public function up(): void
    {
        //
    }

    public function down(): void
    {
        //
    }
};
