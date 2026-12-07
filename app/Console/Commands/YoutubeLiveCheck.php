<?php

namespace App\Console\Commands;

use App\Services\Youtube\LiveBroadcasts;
use App\Services\Youtube\YoutubeApiException;
use Illuminate\Console\Command;

class YoutubeLiveCheck extends Command
{
    protected $signature = 'youtube:live';

    protected $description = 'Zistí, ktoré sledované YouTube kanály práve vysielajú';

    public function handle(LiveBroadcasts $broadcasts): int
    {
        try {
            $this->info('Práve vysiela: ' . $broadcasts->refresh());
        } catch (YoutubeApiException $e) {
            // Odmietnutý kľúč hlási KeyFailureAlert; kvóta sa obnoví sama.
            $this->warn($e->getMessage());

            return self::FAILURE;
        }

        return self::SUCCESS;
    }
}
