<?php

namespace App\Http\Controllers\Public;


use Youtube;
use App\Enums\PostSection;
use App\Models\Post;
use App\Filters\PostFilters;
use App\Services\CreditUser;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use App\Services\VisitModels\ViewRecorder;
use App\Repositories\Contracts\PostRepository;
use App\Http\Controllers\Controller;






class PostController extends Controller
{
    protected PostRepository $post;

    public function __construct(PostRepository $postRepository)
    {
        $this->post = $postRepository;
    }



    public function index(PostFilters $filters)
    {
        // Neplatné číslo strany by ticho vykreslilo prvú (duplicitná adresa),
        // strana za koncom prázdny výpis — oboje presmerujeme na platnú adresu.
        $rawPage = request()->query('page');
        if ($rawPage !== null && (! is_string($rawPage) || ! ctype_digit($rawPage) || (int) $rawPage < 1)) {
            return redirect()->to(request()->fullUrlWithQuery(['page' => null]), 301);
        }

        // Základný výpis (bez hľadania a prepínačov) nesie krátke videá
        // v samostatnom páse, aby nezahltili mriežku. Hľadanie a prepínače
        // ich ukazujú spolu so všetkým ostatným.
        $isDefault = collect($filters->getFilters())->filter(fn ($value) => filled($value))->isEmpty();

        $posts = $this->post->postsInSection(PostSection::Front)
            ->when($isDefault, fn ($query) => $query->notShortVideo())
            ->filter($filters)
            ->paginate(30);

        if ($posts->currentPage() > 1 && $posts->isEmpty()) {
            $last = $posts->lastPage();

            return redirect()->to(request()->fullUrlWithQuery(['page' => $last > 1 ? $last : null]), 302);
        }

        return view('posts.index', [
            'posts' => $posts,
            'persons' => $posts->currentPage() === 1 ? $this->matchingPersons() : collect(),
            'shorts' => $isDefault && $posts->currentPage() === 1
                ? $this->post->postsInSection(PostSection::Front)
                    ->shortVideo()
                    ->latest()
                    ->limit((int) config('buffer.shorts.shelf_limit'))
                    ->get()
                : collect(),
        ]);
    }

    /**
     * Osoby, ktorých meno zodpovedá hľadanému výrazu — výsledky ich ukážu
     * ako karty nad videami. Len osoby s aspoň jedným verejným videom.
     */
    protected function matchingPersons()
    {
        $search = request('search');
        $search = is_string($search) ? mb_substr(trim($search), 0, 100) : '';
        if (mb_strlen($search) < 3) {
            return collect();
        }

        return \App\Models\Person::query()
            ->matching('%' . addcslashes($search, '%_\\') . '%')
            ->withPublicPostsCount()
            ->with('canal')
            ->having('posts_count', '>', 0)
            ->orderByDesc('posts_count')
            ->limit(6)
            ->get();
    }



    public function show(Post $post, ?string $slug = null)
    {
        // Vypnutý kanál odfiltruje middleware `bannedCanal` (routes/web.php).

        // Kanonická adresa je /post/{id}/{slug}. Chýbajúci alebo starý slug
        // (po premenovaní videa) presmeruje natrvalo — inak by každý variant
        // vrátil 200 a Search Console ho viedla ako alternatívnu stránku.
        if ($post->slug !== null && $post->slug !== '' && $slug !== $post->slug) {
            $query = request()->getQueryString();

            return redirect(route('post.show', [$post->id, $post->slug]) . ($query ? '?' . $query : ''), 301);
        }

        // Detail príspevku sa nestránkuje. ?page=N pochádza zo starých odkazov
        // a vracal by 200 s kanonickou adresou bez parametra, čo Search Console
        // vedie ako „Alternatívna stránka so správnou kanonickou značkou".
        if (request()->query->has('page')) {
            $query = http_build_query(request()->except('page'));

            return redirect(route('post.show', [$post->id, $post->slug]) . ($query ? '?' . $query : ''), 301);
        }

        // Zobrazenie sa tu nezapisuje — pošle ho až prehliadač cez view()
        // (resources/js/article.js). Crawlery bez JS a session sa tak do
        // počítadla nedostanú.

        return view('posts.show', [
            'post'    => $post,
            'series'  => $this->series($post),
            'collections' => $post->seminars()->published()->orderBy('title')->get(),
            'persons' => $post->persons()->orderByDesc('person_post.confidence')->orderBy('persons.name')->get(),
            'isSaved' => (bool) auth()->user()?->savedPosts()->whereKey($post->id)->exists(),
        ] + $this->cachedChannelPanels($post));
    }


    /**
     * Panely kanála sú pre všetkých návštevníkov rovnaké a stoja päť dopytov,
     * preto sa neprihlásenému návštevníkovi (crawlery, čitatelia z vyhľadávania)
     * držia päť minút v cache. Prihlásený vidí vždy čerstvé.
     */
    protected function cachedChannelPanels(Post $post): array
    {
        if (auth()->check()) {
            return $this->channelPanels($post);
        }

        // Do cache idú len ID a skalárne hodnoty: `serializable_classes` je
        // false, takže uložené modely by sa vrátili ako __PHP_Incomplete_Class.
        $ids = Cache::remember("post.panels.ids.{$post->id}", now()->addMinutes(5), function () use ($post) {
            $panels = $this->channelPanels($post);

            return [
                'rail'      => $panels['rail']->pluck('id')->all(),
                'railNext'  => $panels['railNext'],
                'railTotal' => $panels['railTotal'],
                'topPosts'  => $panels['topPosts']->pluck('id')->all(),
                'firstPost' => $panels['firstPost']?->id,
                'yearAgo'   => $panels['yearAgo']?->id,
            ];
        });

        $all = array_filter(array_unique(array_merge(
            $ids['rail'],
            $ids['topPosts'],
            [$ids['firstPost'], $ids['yearAgo']]
        )));

        $models = Post::whereIn('id', $all)->get()->keyBy('id');
        $pick   = fn (array $list) => collect($list)->map(fn ($id) => $models->get($id))->filter()->values();

        return [
            'rail'      => $pick($ids['rail']),
            'railNext'  => $ids['railNext'],
            'railTotal' => $ids['railTotal'],
            'topPosts'  => $pick($ids['topPosts']),
            'firstPost' => $ids['firstPost'] ? $models->get($ids['firstPost']) : null,
            'yearAgo'   => $ids['yearAgo'] ? $models->get($ids['yearAgo']) : null,
        ];
    }


    /**
     * Beacon zobrazenia z detailu príspevku. Odpoveď je vždy rovnaká, aby
     * nebolo zvonku vidno, či sa zobrazenie započítalo.
     */
    public function view(Post $post, Request $request, ViewRecorder $recorder)
    {
        $recorder->record($post, $request);

        return response()->noContent();
    }


    /**
     * Seminár (séria prednášok), do ktorého príspevok patrí, s dielmi v poradí.
     * Pivot poradie nemá; import z playlistu zakladá príspevky v poradí
     * playlistu, takže ho drží ID. Diely potrebujú len titulok a odkaz,
     * preto bez väzieb z $with.
     */
    protected function series(Post $post): ?array
    {
        $seminar = $post->seminars()->published()->latest('seminars.id')->first();

        if (! $seminar) {
            return null;
        }

        $parts = $seminar->posts()
            ->without(['favorites', 'images', 'canal'])
            ->published()->available()
            ->orderBy('posts.id')
            ->get(['posts.id', 'posts.title', 'posts.slug', 'posts.video_duration']);

        $index = $parts->search(fn ($part) => $part->id === $post->id);

        // Jediný diel (alebo nezverejnený príspevok) sériu netvorí.
        if ($index === false || $parts->count() < 2) {
            return null;
        }

        return [
            'seminar'  => $seminar,
            'parts'    => $parts,
            'index'    => $index,
            'previous' => $parts->get($index - 1),
            'next'     => $parts->get($index + 1),
        ];
    }


    /**
     * Ďalšia dávka archívu kanála pre vodorovný pás. Vracia hotové karty,
     * nie dáta — pás tak vyzerá rovnako, nech ho vykreslí Blade pri načítaní
     * stránky alebo fetch pri posune vpravo, a karta má jednu predlohu.
     */
    public function rail(Post $post)
    {
        $rail = $this->post->canalRail($post->canal_id, $post->id);

        return response()->json([
            'html' => view('posts._rail-items', ['items' => $rail])->render(),
            // Prázdny kurzor je pre prehliadač znamenie, že archív skončil.
            'next' => optional($rail->nextCursor())->encode(),
        ])->header('X-Robots-Tag', 'noindex, nofollow');
    }


    /**
     * Panely okolo článku: pás archívu pod ním a výbery z kanála v bočnom
     * paneli. Sú to krátke dopyty na indexe organizácie, preto stoja pri
     * sebe — pohľad ich len vykreslí.
     */
    protected function channelPanels(Post $post)
    {
        $rail  = $this->post->canalRail($post->canal_id, $post->id);
        $first = $this->post->firstInCanal($post->canal_id, $post->id);

        // "Pred rokom" má zmysel len v kanáli, ktorý rok prežil; inak by
        // ukazoval ten istý príspevok ako "Ako to začalo".
        $yearAgo = null;
        $moment  = now()->subYear();

        if ($first && $first->created_at->lt($moment)) {
            $yearAgo = $this->post->inCanalBefore($post->canal_id, $post->id, $moment);
        }

        return [
            'rail'      => $rail,
            'railNext'  => optional($rail->nextCursor())->encode(),
            'railTotal' => $this->post->countInCanal($post->canal_id),
            'topPosts'  => $this->post->mostViewedInCanal($post->canal_id, $post->id),
            'firstPost' => $first,
            'yearAgo'   => $yearAgo && $first && $yearAgo->isNot($first) ? $yearAgo : null,
        ];
    }
}
