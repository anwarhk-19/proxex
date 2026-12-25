<?php

namespace App\Enums;

enum PrintFileStatus: string
{
    case Stored = 'stored';
    case Deleting = 'deleting';
    case Deleted = 'deleted';
    case DeletionFailed = 'deletion_failed';
}
