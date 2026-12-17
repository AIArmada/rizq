<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::command('affiliate-network:lock-matured')->hourly()->withoutOverlapping();
Schedule::command('affiliate-network:archive-expired')->hourly()->withoutOverlapping();
Schedule::command('affiliate-network:reconcile')->dailyAt('02:00')->withoutOverlapping();
Schedule::command('affiliate-network:generate-statements')->monthlyOn(1, '03:00')->withoutOverlapping();
Schedule::command('affiliate-network:funding-alerts')->dailyAt('08:00')->withoutOverlapping();
Schedule::command('affiliate-network:integration-health')->dailyAt('09:00')->withoutOverlapping();
