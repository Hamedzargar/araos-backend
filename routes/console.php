<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Nightly: renew bundle inquiries 48h before price expiration.
Schedule::command('inquiries:renew')->dailyAt('23:00');

// Daily: 45-day price expiration check.
Schedule::command('prices:check-expiration')->dailyAt('00:15');
