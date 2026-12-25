<?php

namespace App\Http\Controllers;

use App\Documents\DeletionMonitor;
use Illuminate\Http\Response;

/** For an outside uptime service. If the scheduler stops, nothing inside can raise the alarm. */
class DeletionHealthController
{
    public function __invoke(DeletionMonitor $monitor): Response
    {
        $isHealthy = $monitor->isHealthy();

        return response($isHealthy ? 'ok' : 'failing', $isHealthy ? 200 : 503)
            ->header('Content-Type', 'text/plain')->header('Cache-Control', 'no-store');
    }
}
