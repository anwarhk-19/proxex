<?php

use App\Console\Commands\EraseExpiredDocuments;
use Illuminate\Support\Facades\Schedule;

// Access already ends at the deadline itself. This removes the files.
Schedule::command(EraseExpiredDocuments::class)->everyMinute()->withoutOverlapping(5);
