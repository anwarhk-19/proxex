<?php

use App\Console\Commands\EraseExpiredDocuments;
use App\Console\Commands\PruneMetadata;
use App\Console\Commands\UpdateSubscriptions;
use App\Console\Commands\VerifyDeletions;
use Illuminate\Support\Facades\Schedule;

// Locks are files, so deletion goes on when Redis is down.
Schedule::useCache('file');

// Access already ends at the deadline itself. This removes the files.
Schedule::command(EraseExpiredDocuments::class)->everyMinute()->withoutOverlapping(5);
Schedule::command(VerifyDeletions::class)->everyTenMinutes()->withoutOverlapping(30);
Schedule::command(UpdateSubscriptions::class)->hourly()->withoutOverlapping(30);
Schedule::command(PruneMetadata::class)->hourly()->withoutOverlapping(30);
