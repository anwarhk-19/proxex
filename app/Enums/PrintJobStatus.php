<?php

namespace App\Enums;

/** Outcome as confirmed by the operator. A browser cannot report physical paper output. */
enum PrintJobStatus: string
{
    case Printing = 'printing';
    case Completed = 'completed';
    case Failed = 'failed';
    case Cancelled = 'cancelled';
}
