<?php

namespace App\Enums;

enum PrintSessionStatus: string
{
    case Active = 'active';
    case Closed = 'closed';
    case Expired = 'expired';
    case Revoked = 'revoked';
}
