<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Fase 3: pekerjaan terjadwal Ayom. Di server produksi, scheduler
// Laravel harus berjalan (cron: * * * * * php artisan schedule:run).
Schedule::command('ayom:expire-pending-approvals')->dailyAt('00:30');
Schedule::command('ayom:process-auto-pay-bills')->dailyAt('06:00');
