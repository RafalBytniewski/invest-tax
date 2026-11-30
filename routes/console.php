<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;
use Spatie\ScheduleMonitor\Models\MonitoredScheduledTaskLogItem;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::command('assets:update-prices --all')
    ->weekdays()
    ->dailyAt('18:00')
    ->timezone('America/New_York')
    ->withoutOverlapping()
    ->monitorName('Update asset prices')
    ->graceTimeInMinutes(35)
    ->storeOutputInDb();

Schedule::command('model:prune', [
    '--model' => MonitoredScheduledTaskLogItem::class,
])->daily();
