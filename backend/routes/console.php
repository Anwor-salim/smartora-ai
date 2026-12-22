<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::command('appointments:sync-sheets')->everyMinute()->withoutOverlapping(5);
Schedule::command('smartora:send-reminders')->everyFiveMinutes()->withoutOverlapping(5);
Schedule::command('smartora:publish-instagram-posts')->everyMinute()->withoutOverlapping(5);
Schedule::command('smartora:buffer-auto-reply-comments')->everyFiveMinutes()->withoutOverlapping(3);
Schedule::command('smartora:sendpulse-poll-messages --duration=55 --interval=2')->everyMinute()->runInBackground();
Schedule::command('smartora:sync-instagram-insights')->hourly()->withoutOverlapping();
