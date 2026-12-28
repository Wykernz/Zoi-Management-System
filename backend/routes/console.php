<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Automated daily MySQL backup at 2:00 AM Manila time, keeping the newest 14 dumps
Schedule::command('zoi:backup-db --keep=14')
    ->dailyAt('02:00')
    ->timezone('Asia/Manila')
    ->withoutOverlapping();
