<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

/*
 | The schedule of every company: each entry runs its command inside each ready company (tenants:each), with
 | the frequencies the single schedule had. The locks against overlapping expire in minutes (5 for the watch, 15
 | for the harvest), not in the default day: an interrupted run does not block the next ones.
 */
Schedule::command('tenants:each ai:close-silent')->hourly();
Schedule::command('tenants:each ai:abandon-simulations')->hourly();
Schedule::command('tenants:each ai:watch-replies')->everyMinute()->withoutOverlapping(5);

/*
 | The night harvest is due at 03:00 of the timezone of each company. The timezone lives in the database of the
 | company, so the entry runs every 15 minutes and tenants:each only enters the companies where it is 03:00.
 */
Schedule::command('tenants:each "contacts:harvest-emails --open" --local-time=03:00')->everyFifteenMinutes()->withoutOverlapping(15);
