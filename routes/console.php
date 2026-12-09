<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;
use Spatie\ScheduleMonitor\Models\MonitoredScheduledTaskLogItem;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::command('model:prune', [
    '--model' => MonitoredScheduledTaskLogItem::class,
])->daily();

Schedule::command('assets:update-prices --country=usa')
    ->weekdays()
    ->dailyAt('18:00')
    ->timezone('America/New_York')
    ->withoutOverlapping()
    ->monitorName('Update USA asset prices')
    ->graceTimeInMinutes(35)
    ->storeOutputInDb();

Schedule::command('assets:update-prices --country=poland')
    ->weekdays()
    ->dailyAt('21:00')
    ->timezone('Europe/Warsaw')
    ->withoutOverlapping()
    ->monitorName('Update Poland asset prices')
    ->graceTimeInMinutes(35)
    ->storeOutputInDb();
