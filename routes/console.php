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

// Once per winner: 5 days before a lucky-wheel code expires, nudge them to use it.
Schedule::command('gift-wheel:send-expiry-reminders')
    ->dailyAt('08:00')
    ->timezone('Africa/Cairo')
    ->withoutOverlapping();

// Who is waiting for the store today, sent only when someone is.
Schedule::command('crm:daily-summary')
    ->dailyAt('10:00')
    ->timezone('Africa/Cairo')
    ->withoutOverlapping();

// Whichever way a product became available again (admin, MCP, import), waiting shoppers hear of it.
Schedule::command('stock-alerts:send')
    ->everyFiveMinutes()
    ->withoutOverlapping();
