<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::command('assets:update-prices --country=usa')
    ->weekdays()
    ->dailyAt('18:00')
    ->timezone('America/New_York')
    ->withoutOverlapping();