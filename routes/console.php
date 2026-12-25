<?php

use App\Jobs\EraseDocument;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

// One cron line runs everything, every minute. The commands run inside that one process,
// because shared hosting does not let PHP start others.

// Locks are files, so deletion goes on when the cache is not available.
Schedule::useCache('file');

// Access already ends at the deadline itself. This finds the files whose own job was missed.
Schedule::call(fn () => Artisan::call('proxex:erase-expired'))->name('erase-expired')->everyMinute()->withoutOverlapping(5);
Schedule::call(fn () => Artisan::call('proxex:verify-deletions'))->name('verify-deletions')->everyTenMinutes()->withoutOverlapping(30);
Schedule::call(fn () => Artisan::call('proxex:prune-metadata'))->name('prune-metadata')->hourly()->withoutOverlapping(30);

// Must be last. It stays for the rest of the minute, so a file is deleted in the second it is due.
Schedule::call(fn () => Artisan::call('queue:work', [
    '--queue' => EraseDocument::QUEUE.',default',
    '--sleep' => 1,
    '--max-time' => 55 - min(50, (int) now()->format('s')),
]))->name('queue')->everyMinute();
