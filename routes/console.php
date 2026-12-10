<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Release stock/cart reserved by online orders abandoned at
// Paymob more than 1 hour ago. The command is idempotent, so
// running it hourly (or manually, twice) is safe.
Schedule::command('orders:release-stale-reservations')->hourly();
