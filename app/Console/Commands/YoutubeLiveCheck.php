<?php

namespace App\Console\Commands;

use App\Services\Youtube\LiveBroadcasts;
use App\Services\Youtube\YoutubeApiException;
use Illuminate\Console\Command;

class YoutubeLiveCheck extends Command
{
    protected $signature = 'youtube:live
        {--archive : Prejsť aj záložku Živé (UULV) na YouTube pre plánované a posledné prenosy}';

    protected $description = 'Zistí, ktoré sledované YouTube kanály práve vysielajú, plánujú prenos alebo nedávno vysielali';

    public function handle(LiveBroadcasts $broadcasts): int
    {
        try {
            $live = $broadcasts->refresh((bool) $this->option('archive'));
            $this->info('Práve vysiela: ' . $live);
        } catch (YoutubeApiException $e) {
            // Odmietnutý kľúč hlási KeyFailureAlert; kvóta sa obnoví sama.
            $this->warn($e->getMessage());

            return self::FAILURE;
        }

        return self::SUCCESS;
    }
}
