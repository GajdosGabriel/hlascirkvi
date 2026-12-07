<?php

namespace App\Http\Controllers\Api;

use App\Models\Canal;
use Illuminate\Http\Request;
use App\Http\Controllers\Controller;
use App\Http\Resources\CanalResource;

class CanalController extends Controller
{
    /** `?search=` hľadá zverejnený kanál podľa názvu (modul „Koho hľadáte“). */
    public function index(Request $request)
    {
        $search = mb_substr(trim((string) $request->string('search')), 0, 100);

        $canals = mb_strlen($search) < 2 ? collect() : Canal::query()
            ->without('favorites')
            ->whereNotNull('published')
            ->where('title', 'like', '%' . addcslashes($search, '%_\\') . '%')
            // Názvy začínajúce hľadaným idú prvé: pri „tv“ nesmie „TV LUX“
            // vypadnúť za spoločenstvami, ktoré tie písmená majú uprostred.
            ->orderByRaw('title like ? desc', [addcslashes($search, '%_\\') . '%'])
            ->orderBy('title')
            ->limit(8)
            ->get(['id', 'title']);

        return response()->json([
            'data' => $canals->map(fn (Canal $canal) => ['id' => $canal->id, 'title' => $canal->title]),
        ]);
    }

    public function show(Canal $canal)
    {
        return new CanalResource($canal);
    }
}
