<?php

namespace App\Enums;

/** "verified" means the backend re-checked storage and found nothing left. */
enum DeletionStatus: string
{
    case Scheduled = 'scheduled';
    case Processing = 'processing';
    case Verified = 'verified';
    case Failed = 'failed';
}
