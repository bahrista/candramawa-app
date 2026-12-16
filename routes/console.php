<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Needs one cron entry on the server: * * * * * php /path/to/artisan schedule:run
Schedule::command('db:backup')->dailyAt('02:00');
Schedule::command('media:prune-editor-images')->weeklyOn(0, '03:00');
