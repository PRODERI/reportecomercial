<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// El comando sources:refresh se implementa en Fase 3 (RefreshAllSources).
// Requiere la entrada de cron única en el servidor:
// * * * * * php artisan schedule:run >> /dev/null 2>&1
Schedule::command('sources:refresh')->dailyAt('06:00');
Schedule::command('backup:run --only-db')->dailyAt('19:00');
