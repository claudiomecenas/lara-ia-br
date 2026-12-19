<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::command('bela:close-silent')->hourly();
Schedule::command('bela:abandon-simulations')->hourly();
Schedule::command('bela:watch-replies')->everyMinute()->withoutOverlapping();
Schedule::command('contacts:harvest-emails --open')->dailyAt('03:00')->timezone(config('app.display_timezone'))->withoutOverlapping();
Schedule::command('laratransfer:sync-clients')->dailyAt('02:30')->timezone(config('app.display_timezone'))->withoutOverlapping();
