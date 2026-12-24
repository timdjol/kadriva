<?php

use App\Services\Tmdb\TmdbClient;
use Illuminate\Support\Facades\Schedule;

Schedule::command('tmdb:sync')->dailyAt('04:00')->withoutOverlapping()
    ->when(fn () => TmdbClient::isConfigured());
Schedule::command('queue:prune-failed --hours=168')->daily();
Schedule::command('sources:check')->dailyAt('05:00');
