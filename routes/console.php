<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::command('depreciation:run')
    ->monthlyOn(1, '01:00')
    ->withoutOverlapping()
    ->onOneServer();

// Hourly so a template that failed is retried once its cause is fixed.
Schedule::command('journals:post-recurring')
    ->hourly()
    ->withoutOverlapping()
    ->onOneServer();
