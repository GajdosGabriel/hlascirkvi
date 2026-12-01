<?php
/**
 * Created by PhpStorm.
 * User: Gabriel
 * Date: 16.11.2018
 * Time: 20:18
 */

namespace App\Repositories\Eloquent;

use App\Enums\CanalSection;
use App\Enums\PostSection;
use App\Models\Post;
use Carbon\Carbon;
use App\Repositories\AbstractRepository;
use App\Repositories\Contracts\PostRepository;

class EloquentPostRepository extends AbstractRepository implements PostRepository
{
    public function entity()
    {
        return Post::class;
    }


    /**
     * Zverejnené príspevky jedného výpisu zoskupené po kanáloch. Výpisy
     * z každého kanála ukazujú len prvých pár položiek, preto sa načíta rovno
     * len toľko riadkov — pôvodné get()->groupBy() ťahalo do pamäte celú
     * históriu (pri nedeľných prenosoch vyše 9 000 príspevkov aj s obrázkami)
     * a zvyšok zahodilo.
     */
    public function groupedBySection(PostSection $section, $perCanal = 5)
    {
        $ids = $this->latestIdsPerCanal($section, $perCanal);

        if (empty($ids)) {
            return collect();
        }

        return $this->entity->whereIn('posts.id', $ids)
            ->orderBy('id', 'desc')->get()->groupBy('canal_id');
    }

    /**
     * Id najnovších príspevkov výpisu, najviac $perCanal na kanál.
     * Okenná funkcia to zvládne jedným prechodom cez index, bez triedenia
     * v PHP.
     */
    protected function latestIdsPerCanal(PostSection $section, $perCanal)
    {
        $ranked = \DB::table('posts')
            ->where('posts.section', $section->value)
            ->whereNotNull('posts.published_at')
            ->whereNull('posts.deleted_at')
            ->where(fn ($query) => $query->whereNull('posts.video_available')->orWhere('posts.video_available', true))
            ->where('posts.youtube_blocked', 0)
            ->select('posts.id')
            ->selectRaw('row_number() over (partition by posts.canal_id order by posts.id desc) as poradie');

        return \DB::query()->fromSub($ranked, 'zoradene')
            ->where('poradie', '<=', $perCanal)
            ->pluck('id')
            ->all();
    }


    /**
     * Zverejnené príspevky jedného výpisu. `video_available` drží videá, ktoré
     * na YouTube už nie sú — tie sa nikde neponúkajú.
     */
    public function postsInSection(PostSection $section)
    {
        return $this->entity->published()
            ->section($section)
            ->available();
    }

    protected function unpublished()
    {
        return $this->entity->unpublished();
    }

    public function unpublishedPaginate($perPage)
    {
        return $this->unpublished()->paginate($perPage);
    }

    // For buffer ---------------

    /**
     * Čakajúce príspevky: nezverejnené, s dostupným videom. Predtým to bola
     * neexistencia riadku v `post_updater`, čo si vyžiadalo poddopyt na každý
     * riadok; dnes stačí prázdne `published_at`.
     *
     * Zámerne cez query builder — Post má $with (favorites, images,
     * organization) aj $appends, takže načítanie modelov len kvôli počtu by
     * spustilo niekoľko dopytov na každý riadok.
     */
    protected function waitingPostsQuery(bool $shorts = false)
    {
        $max = (int) config('buffer.shorts.max_seconds');

        return \DB::table('posts')
            // Krátke a ostatné videá čakajú v oddelených frontoch.
            ->when(
                $shorts,
                fn ($query) => $query->whereBetween('posts.video_seconds', [1, $max]),
                fn ($query) => $query->where(fn ($query) => $query
                    ->whereNull('posts.video_seconds')
                    ->orWhere('posts.video_seconds', '>', $max))
            )
            ->whereNull('posts.deleted_at')
            ->where('posts.youtube_blocked', 0)
            ->where(fn ($query) => $query->whereNull('posts.video_available')->orWhere('posts.video_available', true))
            ->whereNull('posts.published_at')
            // Príspevky pozastaveného kanála v bufferi ostávajú, publisher ich
            // však nevidí — nezverejní ich ani nezapočíta do denného plánu.
            ->whereNotIn('posts.canal_id', \DB::table('canals')
                ->where('post_section', CanalSection::Paused->value)
                ->select('id'));
    }

    public function countWaitingPosts(bool $shorts = false)
    {
        return $this->waitingPostsQuery($shorts)->count();
    }

    /** Čakajúce krátke videá od najstaršieho — front je malý, vyberá sa z neho v PHP. */
    public function waitingShorts()
    {
        return $this->waitingPostsQuery(true)
            ->orderBy('posts.created_at')
            ->orderBy('posts.id')
            ->get(['posts.id', 'posts.canal_id', 'posts.created_at']);
    }

    /**
     * Koľko čakajúcich príspevkov pribudlo od zadaného času. Spolu so
     * záznamami v `buffer_publications` z toho vyjde denný prítok, podľa
     * ktorého si publisher nastaví tempo.
     */
    public function countWaitingPostsSince($since)
    {
        return $this->waitingPostsQuery()->where('posts.created_at', '>=', $since)->count();
    }

    /**
     * Kanály s čakajúcimi príspevkami — počet, vek najstaršieho čakajúceho
     * a čas, kedy z kanála naposledy niečo vyšlo. Z toho si publisher vyberá,
     * kto je na rade.
     */
    public function waitingCanals($freshSince = null)
    {
        $canals = $this->waitingPostsQuery()
            ->groupBy('posts.canal_id')
            ->select('posts.canal_id')
            ->selectRaw('count(*) as waiting_count')
            ->selectRaw('min(posts.created_at) as oldest_waiting')
            // Koľko z nich je čerstvých; zvyšok je archív. Podmienený súčet to
            // zvládne v tom istom prechode, netreba druhý dopyt.
            ->selectRaw('sum(case when posts.created_at >= ? then 1 else 0 end) as fresh_count', [$freshSince ?: '1970-01-01'])
            ->get();

        if ($canals->isEmpty()) {
            return $canals;
        }

        $lastPublished = \DB::table('posts')
            ->where('posts.section', PostSection::Front->value)
            ->whereNotNull('posts.published_at')
            ->whereNull('posts.deleted_at')
            // Krátke video nemá kanál posunúť na koniec radu ostatných.
            ->where(fn ($query) => $query
                ->whereNull('posts.video_seconds')
                ->orWhere('posts.video_seconds', '>', (int) config('buffer.shorts.max_seconds')))
            ->whereIn('posts.canal_id', $canals->pluck('canal_id'))
            ->groupBy('posts.canal_id')
            ->selectRaw('posts.canal_id, max(posts.created_at) as last_published')
            ->pluck('last_published', 'posts.canal_id');

        return $canals->map(function ($canal) use ($lastPublished) {
            $canal->last_published = $lastPublished[$canal->canal_id] ?? null;

            return $canal;
        });
    }

    /**
     * Najstarší čakajúci príspevok kanála. V rámci kanála sa ide vždy od
     * najstaršieho — pri výbere najnovšieho (pôvodné správanie) sa staršie
     * príspevky nedostali na rad nikdy a ostávali v bufferi aj roky.
     *
     * $freshSince ohraničí výber na čerstvé príspevky, aby nové videá nečakali
     * za archívom; archív si publisher berie samostatnými slotmi.
     */
    public function nextWaitingPost($canalId, $freshSince = null)
    {
        return $this->entity->whereCanalId($canalId)
            ->unpublished()
            ->available()
            ->notShortVideo()
            ->when($freshSince, fn ($query) => $query->where('created_at', '>=', $freshSince))
            ->orderBy('created_at')
            ->orderBy('id')
            ->first();
    }

    /** Ručné zverejnenie z buffera (App\Http\Controllers\Api\PostController). */
    public function findAndPublishPost($postId)
    {
        $this->publishPost($this->entity->find($postId));
    }

    /**
     * Zverejnenie príspevku. Zaradenie (`section`) sa nemení — to príspevok
     * dostal už pri importe podľa kanála; tu ide len o okamih vydania.
     */
    public function publishPost($post, $publishedAt = null)
    {
        $publishedAt = $publishedAt ?: now();

        // Priame priradenie, nie update() — `created_at` nie je vo $fillable,
        // takže cez hromadné plnenie ticho vypadol a príspevok ostal vo výpise
        // datovaný dňom importu. Práve podľa `created_at` sa radí predný
        // zoznam, čiže staršie príspevky sa po zverejnení nikde neukázali.
        $post->created_at = $publishedAt;
        $post->published_at = $publishedAt;
        $post->save();

        return $post;
    }


    public function getPostsByDatetime()
    {
        return $this->entity
            ->whereYear('created_at', '=', date('Y'))
            ->whereMonth('created_at', '=', date('m'))
            ->whereDay('created_at', '=', date('d'))
            ->get();
    }

    // For buffer ---------------



    public function countUnwatchedSundayServicesVideos()
    {
        // Beží v SetCache, čiže na každej požiadavke. Cez model sa na dopyt
        // dostane globálny scope, soft delete aj video_available — a tým aj
        // index posts_feed_created_index, ktorý rozsah created_at prejde bez
        // toho, aby sa dotýkal celej spojovacej tabuľky.
        $unwatchedVideos = $this->postsInSection(PostSection::Live)
            ->where('created_at', '>', session()->get('lastVisit'))
            ->count();

        if ($unwatchedVideos > 0) {
            session()->put('countUnwatchedVideos', $unwatchedVideos);
        }
    }

    /**
     * Archív kanála pre vodorovný pás na detaile príspevku. Keysetové
     * stránkovanie drží dopyt na indexe posts_canal_created_index aj
     * pri desiatej dávke — offset by sa s každým "ďalej" znovu prehrýzal cez
     * všetky predošlé riadky. Id je v zoradení ako rozhodca: importované
     * príspevky zdieľajú created_at do sekundy a bez neho by kurzor riadky
     * preskakoval.
     */
    public function canalRail($canalId, $exceptId, $perPage = 6)
    {
        return $this->inCanal($canalId)
            ->whereKeyNot($exceptId)
            ->orderBy('created_at', 'desc')
            ->orderBy('id', 'desc')
            ->cursorPaginate($perPage);
    }

    public function countInCanal($canalId)
    {
        return $this->inCanal($canalId)->count();
    }

    /**
     * Zverejnené príspevky kanála. Panely kanála a detailu ukazovali aj videá
     * čakajúce v bufferi, ktoré titulka ešte nepustila von.
     */
    protected function inCanal($canalId)
    {
        return $this->entity->whereCanalId($canalId)->published()->available();
    }

    /**
     * Najsledovanejšie v kanáli. Radí sa podľa stĺpca count_view, nie cez
     * tabuľku `views` — tá drží len posledných 90 dní a pre bočný panel by to
     * bol dopyt nad státisícami riadkov navyše.
     */
    public function mostViewedInCanal($canalId, $exceptId = null, $limit = 5)
    {
        return $this->inCanal($canalId)
            // Profil kanála panel vykresľuje bez toho, aby stál na konkrétnom
            // príspevku. whereKeyNot(null) by sa preložilo na `id <> null`,
            // teda podmienku, ktorú nesplní ani jeden riadok.
            ->when($exceptId, fn ($query) => $query->whereKeyNot($exceptId))
            ->where('count_view', '>', 0)
            ->orderBy('count_view', 'desc')
            ->limit($limit)
            ->get();
    }

    public function firstInCanal($canalId, $exceptId)
    {
        return $this->inCanal($canalId)
            ->whereKeyNot($exceptId)
            ->oldest()
            ->first();
    }

    /**
     * Najbližší starší príspevok k danému okamihu — "pred rokom" v archíve.
     */
    public function inCanalBefore($canalId, $exceptId, $moment)
    {
        return $this->inCanal($canalId)
            ->whereKeyNot($exceptId)
            ->where('created_at', '<=', $moment)
            ->latest()
            ->first();
    }



    /**
     * Súhrn kanála do hlavičky profilu: koľko toho vydal, koľkokrát to niekto
     * otvoril a odkedy pokedy siaha archív. Jeden prechod cez
     * posts_canal_created_index namiesto štyroch samostatných dopytov.
     *
     * Zámerne cez query builder — Post má $with aj $appends, takže načítanie
     * modelov len kvôli súčtu by spustilo niekoľko dopytov na každý riadok.
     */
    public function canalSummary($canalId)
    {
        return \DB::table('posts')
            ->where('canal_id', $canalId)
            ->where('youtube_blocked', 0)
            ->whereNull('deleted_at')
            ->whereNotNull('published_at')
            ->where(fn ($query) => $query->whereNull('video_available')->orWhere('video_available', true))
            ->selectRaw('count(*) as posts_count')
            ->selectRaw('coalesce(sum(count_view), 0) as views_sum')
            ->selectRaw('min(created_at) as first_at')
            ->selectRaw('max(created_at) as last_at')
            ->first();
    }

    /**
     * Mesačný rozpis archívu kanála pre navigátor v bočnom paneli. Vracia
     * riadky rok/mesiac/počet; mesiace bez príspevku v ňom nie sú, prázdne
     * políčka mriežky si doplní pohľad.
     */
    public function canalArchive($canalId)
    {
        return \DB::table('posts')
            ->where('canal_id', $canalId)
            ->where('youtube_blocked', 0)
            ->whereNull('deleted_at')
            ->whereNotNull('published_at')
            ->where(fn ($query) => $query->whereNull('video_available')->orWhere('video_available', true))
            ->selectRaw('year(created_at) as rok, month(created_at) as mesiac, count(*) as pocet')
            ->groupBy('rok', 'mesiac')
            ->orderBy('rok')
            ->orderBy('mesiac')
            ->get();
    }

    /**
     * Posledné komentáre pod príspevkami kanála. Komentáre visia na príspevku
     * polymorfne a stĺpec s kanálom tabuľka `comments` nemá, preto sa ide
     * joinom cez `posts`.
     *
     * Vracia holé riadky: cez model by si každý komentár dotiahol celý
     * príspevok aj s obrázkami, kanálom a obľúbenými, hoci panel z neho
     * potrebuje len titulok a slug. Meno autora nesie stĺpec `user_name` —
     * komentáre z importu vlastného užívateľa nemajú.
     */
    public function latestCommentsInCanal($canalId, $limit = 6)
    {
        return $this->canalCommentsQuery($canalId)
            ->orderBy('comments.created_at', 'desc')
            ->limit($limit)
            ->select([
                'comments.id',
                'comments.body',
                'comments.created_at',
                'comments.user_name',
                'posts.id as post_id',
                'posts.title as post_title',
                'posts.slug as post_slug',
            ])
            ->get();
    }

    public function countCommentsInCanal($canalId)
    {
        return $this->canalCommentsQuery($canalId)->count();
    }

    protected function canalCommentsQuery($canalId)
    {
        return \DB::table('comments')
            ->join('posts', 'posts.id', '=', 'comments.commentable_id')
            ->where('comments.commentable_type', Post::class)
            ->where('posts.canal_id', $canalId)
            ->where('posts.youtube_blocked', 0)
            ->whereNotNull('posts.published_at')
            ->where(fn ($query) => $query->whereNull('posts.video_available')->orWhere('posts.video_available', true))
            ->whereNotNull('comments.published')
            ->whereNull('comments.deleted_at')
            ->whereNull('posts.deleted_at');
    }


    /*
     *  Najsledovanejšie videa
     */
    public function newlleterMostVisited()
    {
        return $this->entity->published()->available()->where('created_at', '>', Carbon::now()->subDays(30))
        ->orderByViewsInPeriod(30);
    }
}
