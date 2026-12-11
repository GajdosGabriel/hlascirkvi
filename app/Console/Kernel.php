<?php

namespace App\Console;

use App\Jobs\QueueHeartbeat;
use App\Models\PendingComment;
use App\Models\PendingFavorite;
use App\Models\PendingPrayer;
use App\Models\PendingRegistration;
use App\Models\SystemLog;
use App\Services\Dashboard\AdminDashboardStats;
use App\Services\OperationsHealth;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Console\Kernel as ConsoleKernel;
use Illuminate\Support\Facades\Cache;

class Kernel extends ConsoleKernel
{
    /**
     * Define the application's command schedule.
     *
     * @return void
     */
    protected function schedule(Schedule $schedule)
    {
        /*
         * Príkazy siahajúce na cudzie API majú withoutOverlapping(). YouTube
         * klient (App\Services\Youtube\YoutubeApi) má timeout aj retry, beh
         * cez stovky kanálov však trvá dlhšie ako interval niektorých
         * spustení — bez zámku by sa na seba navrstvili.
         *
         * Beh cez všetky kanály je len jeden denne: každý ďalší míňa kvótu
         * YouTube API (chyby quotaExceeded).
         */
        $schedule->command('UserSearchByChannelAndPlaylist')->dailyAt('16:24')->withoutOverlapping(120);

        // Buffer sa vypúšťa po jednom počas celého dňa. Príkaz beží často, ale
        // väčšina behov len skončí — sám si drží denný plán nepravidelných
        // časov (config/buffer.php), aby to nevyzeralo ako dávka o 16:24.
        $schedule->command('PublisherBufferVideo')
            ->everyFiveMinutes()
            ->between('06:50', '21:30')
            ->withoutOverlapping(10);

        // Zdroje modlitbových úmyslov: zoznam je v config/prayer.php.
        foreach (config('prayer.sources', []) as $source) {
            if ($source['enabled'] ?? false) {
                $schedule->command($source['command'])
                    ->hourlyAt($source['minute'] ?? 0)
                    ->withoutOverlapping(120);
            }
        }

        // Živé a ohlásené prenosy (/online-prenosy). RSS nestojí kvótu,
        // overenie stavu len pár jednotiek na beh.
        $schedule->command('youtube:live')->everyTenMinutes()->withoutOverlapping(15);

        // Záložka Živé (UULV) — doplní ohlásené prenosy vytlačené z RSS a archív
        // posledných skutočných živých prenosov (~30 jednotiek kvóty / beh).
        $schedule->command('youtube:live --archive')->cron('5 */2 * * *')->withoutOverlapping(20);

        $schedule->command('youtube:comments')->hourlyAt(17)->withoutOverlapping(55);

        // Kto vo videu vystupuje: nové príspevky (pravidlá, AI len keď je
        // zapnutá v /admin/ai) a prepočet „kto v kanáli pôsobí".
        $schedule->command('persons:detect')->hourlyAt(37)->withoutOverlapping(55);
        $schedule->command('comments:moderate')->dailyAt('03:45')->withoutOverlapping(120);

        // Zhrnutia sa automaticky kontrolujú iba pred vydaním z buffera.
        $schedule->command('canals:enrich')->everyFifteenMinutes()->withoutOverlapping(30);

        // Hosť z YouTube na webe odpovedať nemôže — po 3 hodinách za neho
        // zareaguje portál (App\Services\GuestReplier).
        $schedule->command('comments:reply-to-guests')->everyFifteenMinutes()->withoutOverlapping(30);

        $schedule->command('prayer:fulfilledOrNotYet')->dailyAt('17:20')->withoutOverlapping(120);

        // Tabuľka `views` je len pamäť na „tento návštevník tu dnes už bol",
        // trvalý počet drží posts.count_view. Bez preriedenia by rástla donekonečna.
        $schedule->command('app:views-prune')->dailyAt('03:20')->withoutOverlapping(120);

        // Denník udalostí (admin → Denník) je krátka pamäť: info po mesiaci,
        // chyby po troch (config/logging.php → system_log). Maže po dávkach.
        $schedule->command('model:prune', ['--model' => [SystemLog::class]])
            ->dailyAt('03:25')
            ->withoutOverlapping(120);

        // Cache sama exspirované položky nemaže, kým ich niekto neprečíta –
        // bez toho súborová narástla na milióny súborov a desiatky GB.
        // Počítadlá throttle sú odvtedy v tabuľke `cache` (cache.limiter).
        $schedule->command('cache:prune-expired')->hourlyAt(50)->withoutOverlapping(55);

        // Nečinné relácie hostí (boti) – inak ich je v tabuľke stovky tisíc.
        $schedule->command('sessions:prune-guests')->hourlyAt(52)->withoutOverlapping(55);

        // IP posledného prihlásenia sa drží 90 dní od prihlásenia.
        $schedule->command('users:prune-login-ips')->dailyAt('03:30')->withoutOverlapping(120);

        // Nepotvrdené registrácie z formulára (App\Models\PendingRegistration)
        // po vypršaní odkazu. Skutočný účet z nich nikdy nevznikol.
        // Rovnako nepotvrdené modlitby a komentáre (PendingPrayer, PendingComment).
        $schedule->command('model:prune', ['--model' => [
            PendingRegistration::class,
            PendingPrayer::class,
            PendingComment::class,
            PendingFavorite::class,
        ]])
            ->dailyAt('03:27')
            ->withoutOverlapping(120);

        // Vypršané tokeny: API prístupy Sanctum (deň po vypršaní, nech je
        // pri 401 ešte vidno, že token existoval) a odkazy na obnovu hesla.
        $schedule->command('sanctum:prune-expired', ['--hours' => 24])
            ->dailyAt('03:28')
            ->withoutOverlapping(120);
        $schedule->command('auth:clear-resets')->dailyAt('03:29')->withoutOverlapping(120);

        // Po troch dňoch bez potvrdenia jedna pripomienka. Hodinovo, aby
        // prišla zhruba v tú dennú dobu, keď sa človek registroval.
        $schedule->command('registrations:remind')->hourlyAt(12)->withoutOverlapping(50);
        $schedule->command('pending:remind')->hourlyAt(14)->withoutOverlapping(50);

        // Liturgické čítania z KBS na 45 dní dopredu. Chýbajúce dni si síce
        // stránka stiahne aj sama, ale výpadok KBS tak web neucíti.
        $schedule->command('liturgia:stiahnut')->dailyAt('03:35')->withoutOverlapping(120);

        // Opraviteľné chyby z laravel.log e-mailom (config/logging.php → report).
        $schedule->command('logs:report-errors')->everyTenMinutes()->withoutOverlapping(30);

        // Prevádzkový monitor (config/operations.php): scheduler zapíše svoj
        // čas a pošle do fronty malú úlohu, ktorej spracovanie zapíše čas
        // workera. ops:check pri zastaranom heartbeate zaloguje chybu a tú
        // odošle logs:report-errors e-mailom. Úplný výpadok schedulera tým
        // odhalený nie je — ops:check spúšťa ten istý scheduler.
        if (config('operations.enabled')) {
            $schedule->call(function () {
                Cache::put('ops:scheduler-heartbeat', now()->timestamp, now()->addDay());
                // Najviac jeden probe za 5 minút; funguje aj pri viacerých scheduleroch.
                // Pri sync fronte by probe len predstieral bežiaci worker.
                if (! OperationsHealth::queueIsSynchronous() && Cache::add('ops:probe-dispatched', true, 290)) {
                    QueueHeartbeat::dispatch();
                }
            })->name('operations-heartbeats')->everyFiveMinutes()->withoutOverlapping(10);
            $schedule->command('ops:check')->everyFiveMinutes()->withoutOverlapping(10);
        }

        // Úvod administrácie počíta súhrny cez celé tabuľky; drží sa zahriaty
        // v cache, aby sa /admin/home neotváral sekundu a viac.
        $schedule->call(fn () => app(AdminDashboardStats::class)->warm())
            ->name('admin:dashboard-warm')
            ->everyFiveMinutes()
            ->withoutOverlapping(120);
    }

    /**
     * Register the commands for the application.
     *
     * @return void
     */
    protected function commands()
    {
        $this->load(__DIR__.'/Commands');

        require base_path('routes/console.php');
    }
}
