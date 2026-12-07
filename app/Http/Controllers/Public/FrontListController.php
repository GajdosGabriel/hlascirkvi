<?php

namespace App\Http\Controllers\Public;

use App\Enums\CanalIdentityMode;
use App\Http\Controllers\Controller;
use App\Services\FrontList\FrontList;
use Illuminate\Http\Request;

/**
 * Celý predný zoznam kanálov — osobnosti aj cirkvi a spoločenstvá, abecedne.
 * Karty v bočnom paneli ukazujú len pár kanálov (config frontlist.card_limit)
 * a zvyšok je za odkazom sem.
 */
class FrontListController extends Controller
{
    public function index(Request $request, FrontList $frontList)
    {
        $search = $request->query('search');
        $search = is_string($search) ? mb_substr(trim($search), 0, 100) : '';
        $found = $search !== '' ? $frontList->search($search) : null;

        return view('frontlist.index', [
            'search' => $search,
            'groups' => collect(CanalIdentityMode::cases())
                ->map(fn (CanalIdentityMode $type) => [
                    'type' => $type,
                    'canals' => $found?->where('identity_mode', $type)->values() ?? $frontList->all($type),
                ])
                ->filter(fn (array $group) => $group['canals']->isNotEmpty()),
        ]);
    }
}
