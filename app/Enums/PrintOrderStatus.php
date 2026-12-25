<?php

namespace App\Enums;

enum PrintOrderStatus: string
{
    case Uploaded = 'uploaded';
    case Pending = 'pending';
    case Accepted = 'accepted';
    case Printing = 'printing';
    case Completed = 'completed';
    case Failed = 'failed';
    case Cancelled = 'cancelled';
    case Expired = 'expired';
    case Deleted = 'deleted';
}
