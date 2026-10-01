<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Artisan::command('seats:expire', function () {
    $expired = app(\App\Services\SeatService::class)->expireOverdueHolds();
    $this->info(sprintf('Expired overdue seat holds: %d', $expired));
})->purpose('Release seats whose hold window expired, with an audit entry');
