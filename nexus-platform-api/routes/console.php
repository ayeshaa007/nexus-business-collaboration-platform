<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// In-app reminders for meetings starting within the next hour. The unique
// notification dedupe key prevents duplicates if the scheduler overlaps.
Schedule::command('meetings:send-reminders --minutes=60')
    ->everyFiveMinutes()
    ->withoutOverlapping();
