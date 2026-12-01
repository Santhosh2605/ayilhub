<?php

use Illuminate\Support\Facades\Schedule;

/*
|--------------------------------------------------------------------------
| Scheduled tasks
|--------------------------------------------------------------------------
| Requires a single cron entry on the server:
|
|   * * * * * cd /var/www/ayilarc && php artisan schedule:run >> /dev/null 2>&1
|
| Order matters. The nightly backup runs first; pruning diagram files and
| expiring old archives only happen afterwards, so a retention job can never
| remove something the night's backup has not captured yet.
*/

// 01:30 — full backup (database dump + diagram files + manifest).
Schedule::command('backup:run')
    ->dailyAt('01:30')
    ->withoutOverlapping()
    ->onFailure(fn () => logger()->error('Scheduled backup:run failed to start'));

// 03:00 — rehearse a restore of the newest unverified archive.
// An archive is not trusted until this has succeeded against it.
Schedule::command('backup:verify-restore')
    ->dailyAt('03:00')
    ->withoutOverlapping()
    ->runInBackground();

// 04:00 — apply the archive retention policy (7 daily / 4 weekly).
Schedule::command('backup:prune')->dailyAt('04:00')->withoutOverlapping();

// 04:30 — empty the diagram recycle bin past its retention window.
// Takes the backup lock, so it yields if anything is still running.
Schedule::command('diagrams:prune')->dailyAt('04:30')->withoutOverlapping();
