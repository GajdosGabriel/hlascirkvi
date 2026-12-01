<?php

/**
 * Created by PhpStorm.
 * User: Gabriel
 * Date: 24.08.2018
 * Time: 7:51
 */

namespace App\Services;

use App\Models\BufferPublication;
use App\Models\Post;
use App\Notifications\Admin\BufeerIsEmpty;
use App\Repositories\Contracts\PostRepository;
use App\Repositories\Contracts\UserRepository;
use App\Services\Buffer\PublishPlan;
use App\Services\SystemLog\Recorder;
use Carbon\CarbonImmutable;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Vypúšťa príspevky z buffera po jednom počas dňa.
 *
 * Príkaz beží často (každých pár minút), ale zverejní len vtedy, keď dozrel
 * najbližší slot z denného plánu — pozri App\Services\Buffer\PublishPlan
 * a config/buffer.php. Väčšina behov teda skončí bez zásahu a v zozname
 * pribúda po jednom v nepravidelných časoch.
 *
 * Krátke videá (config buffer.shorts) idú mimo tohto plánu: majú vlastný front,
 * nerátajú sa do dennej kvóty a vychádzajú po dávkach v pevných časoch — pozri
 * shorts().
 */
class Buffer
{
    protected $post;

    protected PublishPlan $plan;

    public function __construct(PostRepository $postRepository, PublishPlan $plan)
    {
        $this->post = $postRepository;
        $this->plan = $plan;
    }

    /**
     * Jeden beh publishera. Vráti zverejnený príspevok, alebo null, ak sa
     * (zatiaľ) nemá čo diať.
     */
    public function handler(bool $force = false): ?Post
    {
        $now = CarbonImmutable::now();
        $status = $this->status($now);

        if ($status['waiting'] === 0) {
            return null;
        }

        if (! $force && ! $this->isTime($status, $now)) {
            return null;
        }

        $choice = $this->pickPost($now, $status);

        if ($choice === null) {
            return null;
        }

        return $this->publish(
            $choice['post'],
            $this->publishedAt($now, $force ? null : $status['next_slot']),
            $choice['archive']
        );
    }

    /**
     * Dávka krátkych videí. Vyjde najviac jedna za každý čas z configu; po
     * výpadku cronu sa dobehne len posledný zmeškaný, nie všetky naraz.
     *
     * @return Collection<int, Post> zverejnené videá; prázdne, ak sa nemá čo diať
     */
    public function shorts(bool $force = false): Collection
    {
        $now = CarbonImmutable::now();
        $slot = $force ? $now : $this->shortSlots($now)->last(fn (CarbonImmutable $time) => $time->lte($now));

        if ($slot === null || (! $force && $this->shortBatchDone($slot))) {
            return collect();
        }

        $published = collect();

        foreach ($this->pickShorts($now) as $index => $choice) {
            $post = Post::find($choice->id);

            if ($post === null) {
                continue;
            }

            try {
                // O sekundu staršie každé ďalšie — pás drží poradie výberu.
                $published->push($this->publish($post, $now->subSeconds($index), $choice->archive, $slot, true));
            } catch (Throwable $e) {
                Log::error('Buffer: zverejnenie krátkeho videa zlyhalo', [
                    'post_id' => $post->id,
                    'error' => $e->getMessage(),
                ]);
            }
        }

        return $published;
    }

    /**
     * Stav frontu krátkych videí pre konzolu a admin.
     *
     * @return array{waiting:int, done_today:int, times:list<CarbonImmutable>, next_slot:?CarbonImmutable}
     */
    public function shortsStatus(?CarbonImmutable $now = null): array
    {
        $now = $now ?: CarbonImmutable::now();
        $slots = $this->shortSlots($now);
        $due = $slots->last(fn (CarbonImmutable $time) => $time->lte($now));

        return [
            'waiting' => $this->post->countWaitingPosts(true),
            'done_today' => BufferPublication::onDate($now)->where('is_short', true)->count(),
            'times' => $slots->all(),
            // Dozretá a ešte nevydaná dávka vyjde pri najbližšom behu.
            'next_slot' => $due !== null && ! $this->shortBatchDone($due)
                ? $due
                : $slots->first(fn (CarbonImmutable $time) => $time->gt($now)),
        ];
    }

    /** @return Collection<int, CarbonImmutable> */
    protected function shortSlots(CarbonImmutable $now): Collection
    {
        return collect(config('buffer.shorts.times'))
            ->sort()
            ->values()
            ->map(fn (string $time) => $now->setTimeFromTimeString($time));
    }

    protected function shortBatchDone(CarbonImmutable $slot): bool
    {
        return BufferPublication::onDate($slot)
            ->where('is_short', true)
            ->where('slot_at', '>=', $slot)
            ->exists();
    }

    /**
     * Zloženie dávky: pár najstarších z archívu, zvyšok čerstvé. Kanály sa
     * striedajú (prvý je ten, z ktorého sa najdlhšie nič krátke neukázalo)
     * a žiadny nedostane viac ako svoj strop na dávku. Keď jedna kôpka
     * nestačí, doplní ju druhá.
     */
    protected function pickShorts(CarbonImmutable $now): Collection
    {
        $size = max(0, (int) config('buffer.shorts.per_batch'));
        $perCanal = max(1, (int) config('buffer.shorts.max_per_canal'));
        $freshSince = $now->subDays((int) config('buffer.archive_after_days'))->toDateTimeString();

        [$archive, $fresh] = $this->post->waitingShorts()
            ->map(function ($post) use ($freshSince) {
                $post->archive = $post->created_at < $freshSince;

                return $post;
            })
            ->partition(fn ($post) => $post->archive);

        $lastShown = BufferPublication::where('is_short', true)
            ->selectRaw('canal_id, max(slot_at) as shown_at')
            ->groupBy('canal_id')
            ->pluck('shown_at', 'canal_id');

        // Najprv prvé video z každého kanála, až potom druhé.
        $turns = [];
        $fresh = $fresh->values()
            ->each(function ($post) use (&$turns) {
                $post->turn = $turns[$post->canal_id] = ($turns[$post->canal_id] ?? 0) + 1;
            })
            ->sortBy([
                fn ($a, $b) => $a->turn <=> $b->turn,
                fn ($a, $b) => ($lastShown[$a->canal_id] ?? '') <=> ($lastShown[$b->canal_id] ?? ''),
                fn ($a, $b) => $a->created_at <=> $b->created_at,
            ]);

        $picked = collect();
        $used = [];

        $take = function (Collection $candidates, int $limit) use ($picked, &$used, $perCanal, $size) {
            foreach ($candidates as $post) {
                if ($limit <= 0 || $picked->count() >= $size) {
                    return;
                }

                if ($picked->has($post->id) || ($used[$post->canal_id] ?? 0) >= $perCanal) {
                    continue;
                }

                $picked->put($post->id, $post);
                $used[$post->canal_id] = ($used[$post->canal_id] ?? 0) + 1;
                $limit--;
            }
        };

        $archiveShare = min($size, max(0, (int) config('buffer.shorts.archive_per_batch')));

        $take($fresh, $size - $archiveShare);
        $take($archive, $archiveShare);
        $take($fresh, $size);
        $take($archive, $size);

        return $picked->values();
    }

    /**
     * Stav pre dnešok — pre konzolu aj pre admin výpis buffera.
     *
     * @return array{waiting:int, done_today:int, archive_today:int, inflow:float,
     *               plan:list<CarbonImmutable>, next_slot:?CarbonImmutable,
     *               last_publication:?CarbonImmutable}
     */
    public function status(?CarbonImmutable $now = null): array
    {
        $now = $now ?: CarbonImmutable::now();

        $waiting = $this->post->countWaitingPosts();
        $today = BufferPublication::onDate($now)->where('is_short', false)->orderBy('slot_at')->get();
        $doneToday = $today->count();

        // Plán sa počíta z frontu na začiatku dňa (čakajúce + dnes vydané),
        // inak by sa počas dňa skracoval sám sebe pod rukami.
        $inflow = $this->inflow($now);
        $plan = $this->plan->forDate($now, $waiting + $doneToday, $inflow);

        return [
            'waiting' => $waiting,
            'done_today' => $doneToday,
            'archive_today' => $today->where('archive', true)->count(),
            'inflow' => $inflow,
            'plan' => $plan,
            'next_slot' => $plan[$doneToday] ?? null,
            'last_publication' => $today->last()?->created_at
                ? CarbonImmutable::instance($today->last()->created_at)
                : null,
        ];
    }

    /**
     * Denný prítok do buffera — čo v ňom za posledné dni pribudlo, plus čo
     * z neho medzitým vyšlo. Publisher podľa toho drží tempo s importom,
     * aby front nerástol donekonečna.
     */
    protected function inflow(CarbonImmutable $now): float
    {
        $days = max(1, (int) config('buffer.daily.inflow_days'));
        $since = $now->subDays($days);

        // Rozhodujú príchody, nie odchody: čo v okne pribudlo a ešte čaká, plus
        // čo v ňom pribudlo a medzitým už vyšlo. Keby sa zverejnenia rátali
        // podľa dňa vydania, rozpúšťanie archívu by si nafúklo prítok samo
        // sebou a v dennej kvóte by archívu neostal ani slot.
        $arrived = $this->post->countWaitingPostsSince($since)
            + BufferPublication::where('is_short', false)->where('arrived_at', '>=', $since)->count();

        return $arrived / $days;
    }

    /**
     * Dozrel slot? Okrem plánu drží aj minimálny odstup — po výpadku cronu sa
     * tak zmeškané sloty rozpustia postupne, nevyjdú naraz.
     */
    protected function isTime(array $status, CarbonImmutable $now): bool
    {
        if ($status['next_slot'] === null || $now->lt($status['next_slot'])) {
            return false;
        }

        $gap = (int) config('buffer.min_gap_minutes');

        return $status['last_publication'] === null
            || $status['last_publication']->lte($now->subMinutes($gap));
    }

    /**
     * Kto je na rade — a či sa siaha po čerstvom príspevku, alebo do archívu.
     *
     * Denná kvóta sa skladá z prítoku a z rozpúšťania starého frontu, takže
     * rovnako sa delia aj sloty: väčšina patrí čerstvým videám, zvyšok archívu,
     * rovnomerne rozsypaný pomedzi ne. Keď na jednu z tých dvoch kôp nič
     * nezostane, slot prevezme tá druhá — nech deň nezostane prázdny.
     *
     * @return array{post: Post, archive: bool}|null
     */
    protected function pickPost(CarbonImmutable $now, array $status): ?array
    {
        $freshSince = $now->subDays((int) config('buffer.archive_after_days'));
        $canals = $this->post->waitingCanals($freshSince);

        $order = $this->archiveTurn($status) ? ['archive', 'fresh'] : ['fresh', 'archive'];

        foreach ($order as $kind) {
            $post = $kind === 'archive'
                ? $this->fromArchive($canals, $now)
                : $this->fromFresh($canals, $now, $freshSince);

            if ($post !== null) {
                return ['post' => $post, 'archive' => $kind === 'archive'];
            }
        }

        return null;
    }

    /**
     * Pripadol tento slot archívu? Archívnych slotov je za deň toľko, o koľko
     * kvóta presahuje denný prítok, a rozdelia sa po dni rovnomerne.
     */
    protected function archiveTurn(array $status): bool
    {
        $quota = max(1, count($status['plan']));
        $archive = max(0, $quota - (int) ceil($status['inflow']));

        if ($archive === 0) {
            return false;
        }

        $done = $status['done_today'];

        return (int) floor(($done + 1) * $archive / $quota) > (int) floor($done * $archive / $quota);
    }

    /**
     * Čerstvý príspevok. Na rade je kanál, z ktorého sa najdlhšie nič
     * neukázalo, pri zhode ten s najstarším čakajúcim príspevkom.
     */
    protected function fromFresh($canals, CarbonImmutable $now, CarbonImmutable $freshSince): ?Post
    {
        $candidates = $this->underDailyLimit(
            $canals->filter(fn ($canal) => $canal->fresh_count > 0),
            $now
        )->sortBy([
            // null = z kanála ešte nikdy nič nevyšlo, ide prvý
            fn ($a, $b) => ($a->last_published ?? '') <=> ($b->last_published ?? ''),
            fn ($a, $b) => $a->oldest_waiting <=> $b->oldest_waiting,
        ]);

        $canal = $this->withoutLastCanal($candidates, $now)->first();

        return $canal
            ? $this->post->nextWaitingPost($canal->canal_id, $freshSince)
            : null;
    }

    /**
     * Kúsok starého frontu — vždy ten úplne najstarší, ktorý ešte čaká.
     */
    protected function fromArchive($canals, CarbonImmutable $now): ?Post
    {
        $canal = $this->underDailyLimit(
            $canals->filter(fn ($canal) => $canal->waiting_count > $canal->fresh_count),
            $now
        )->sortBy(fn ($canal) => $canal->oldest_waiting)->first();

        return $canal
            ? $this->post->nextWaitingPost($canal->canal_id)
            : null;
    }

    /**
     * Kanály, ktoré dnes ešte nevyčerpali svoj strop. Ak čaká jediný kanál,
     * strop sa neuplatní — nie je čo striedať a deň by inak stíchol.
     */
    protected function underDailyLimit($canals, CarbonImmutable $now)
    {
        if ($canals->count() < 2) {
            return $canals->values();
        }

        $limit = (int) config('buffer.max_per_canal');

        $publishedToday = BufferPublication::onDate($now)
            ->where('is_short', false)
            ->selectRaw('canal_id, count(*) as pocet')
            ->groupBy('canal_id')
            ->pluck('pocet', 'canal_id');

        return $canals
            ->filter(fn ($canal) => ($publishedToday[$canal->canal_id] ?? 0) < $limit)
            ->values();
    }

    /**
     * Dva príspevky z toho istého kanála za sebou prezradia automat.
     */
    protected function withoutLastCanal($canals, CarbonImmutable $now)
    {
        if ($canals->count() < 2) {
            return $canals->values();
        }

        $last = BufferPublication::onDate($now)->where('is_short', false)->orderByDesc('id')->value('canal_id');

        return $canals
            ->reject(fn ($canal) => $canal->canal_id == $last)
            ->values();
    }

    /**
     * Čas, ktorý sa zapíše príspevku. Slot má nepravidelnú minútu aj sekundu
     * (napr. 9:23:41), zatiaľ čo cron beží po piatich minútach — ak sa slot
     * stihol, použije sa on. Pri dobiehaní staršieho slotu by bol príspevok
     * datovaný spätne, tam sa použije aktuálny čas.
     */
    protected function publishedAt(CarbonImmutable $now, ?CarbonImmutable $slot): CarbonImmutable
    {
        if ($slot !== null && $slot->between($now->subMinutes(20), $now)) {
            return $slot;
        }

        return $now;
    }

    protected function publish(
        Post $post,
        CarbonImmutable $at,
        bool $archive = false,
        ?CarbonImmutable $slot = null,
        bool $short = false
    ): Post {
        // Zverejnenie prepíše created_at časom vydania, tak si čas importu
        // odložíme skôr, než sa stratí.
        $arrivedAt = $post->created_at;

        // Titulky a AI spracujeme pred vydaním, mimo databázovej transakcie.
        // Z krátkeho videa nie je čo zhŕňať.
        if (! $short) {
            $this->prepareSummary($post);
        }
        $this->preparePersons($post);

        $post = DB::transaction(function () use ($post, $at, $archive, $arrivedAt, $slot, $short) {
            $this->post->publishPost($post, $at);

            BufferPublication::create([
                'post_id' => $post->id,
                'canal_id' => $post->canal_id,
                'slot_at' => $slot ?? $at,
                'archive' => $archive,
                'is_short' => $short,
                'arrived_at' => $arrivedAt,
            ]);

            return $post;
        });

        Recorder::info('buffer', 'published', (string) $post->title,
            status: 'ok',
            subject: $post,
            context: ['canal_id' => $post->canal_id, 'archive' => $archive ?: null, 'short' => $short ?: null, 'at' => $at->toDateTimeString()],
        );

        return $post;
    }

    public function ifBufferIsEmpty(UserRepository $userRepository)
    {
        Notification::send($userRepository->usersHasRoleAdmin(), new BufeerIsEmpty);
    }

    /**
     * Kto vo videu vystupuje — najneskôr pri vydaní, ak to ešte neurobil
     * hodinový persons:detect. Chyba vydanie nezastaví.
     */
    protected function preparePersons(Post $post): void
    {
        if ($post->persons_checked_at !== null) {
            return;
        }

        try {
            app(\App\Services\Persons\PersonDetector::class)->detect($post);
        } catch (Throwable $e) {
            Log::warning('Buffer: rozpoznanie osôb zlyhalo', [
                'post_id' => $post->id,
                'error' => $e->getMessage(),
            ]);
        }
    }

    protected function prepareSummary(Post $post): void
    {
        if (! $post->video_id || $post->summary_generated_at !== null || filled($post->summary)) {
            return;
        }

        try {
            $summarizer = app(PostSummarizer::class);
            if ($summarizer->enabled() && $summarizer->isConfigured() && ! $summarizer->budgetExhausted()) {
                $summarizer->summarizeAndStore($post);
            }
        } catch (Throwable $e) {
            Log::warning('Buffer: kontrola zhrnutia zlyhala', [
                'post_id' => $post->id,
                'error' => $e->getMessage(),
            ]);
        }
    }
}
