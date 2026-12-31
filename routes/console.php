<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote')->hourly();

/**
 * HIGEST Wallet Automated Daily Reconciliation Scheduler (02:00 AM)
 */
Schedule::command('wallet:verify-ledger --notify')
    ->dailyAt('02:00')
    ->withoutOverlapping()
    ->onOneServer();

/**
 * HIGEST Wallet Promotions Outbox Worker (Every Minute)
 */
Schedule::command('wallet:promotions:process-outbox --batch=50 --lease=60')
    ->everyMinute()
    ->withoutOverlapping()
    ->runInBackground();

/**
 * HIGEST Unclosed Orders Periodic Reminder Scheduler (09:00 AM Daily)
 */
Schedule::command('orders:check-unclosed-reminders')
    ->dailyAt('09:00')
    ->withoutOverlapping()
    ->runInBackground();

/**
 * HIGEST AliExpress Stale/Missing Shipping Sync Scheduler (04:30 AM Daily)
 * Runs 1 hour after product sync (03:30 AM) to avoid API contention.
 */
Schedule::command('aliexpress:sync-shipping --stale-days=7')
    ->dailyAt('04:30')
    ->withoutOverlapping()
    ->runInBackground();
