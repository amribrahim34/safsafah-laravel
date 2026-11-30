<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::command('products:clear-expired-discounts')
    ->dailyAt('06:00')
    ->timezone('Africa/Cairo');

Schedule::command('feeds:google-merchant')
    ->dailyAt('06:30')
    ->timezone('Africa/Cairo');
