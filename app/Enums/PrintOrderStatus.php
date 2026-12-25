<?php

namespace App\Enums;

enum PrintOrderStatus: string
{
    case Uploaded = 'uploaded';
    case Pending = 'pending';
    case Printing = 'printing';
    case Completed = 'completed';
    case Cancelled = 'cancelled';
    case Expired = 'expired';
    case Deleted = 'deleted';
}
