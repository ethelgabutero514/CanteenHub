<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::command('import:run')->dailyAt('02:00')->withoutOverlapping()->timezone('Asia/Manila');
Schedule::command('holidays:sync')->monthlyOn(1, '03:00')->timezone('Asia/Manila');
Schedule::command('audit:chain verify')->dailyAt('02:30')->timezone('Asia/Manila');