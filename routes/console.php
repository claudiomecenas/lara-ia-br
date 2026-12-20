<?php

use App\Support\LocalTime;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::command('ai:close-silent')->hourly();
Schedule::command('ai:abandon-simulations')->hourly();
Schedule::command('ai:watch-replies')->everyMinute()->withoutOverlapping();
Schedule::command('contacts:harvest-emails --open')->dailyAt('03:00')->timezone(LocalTime::timezone())->withoutOverlapping();
