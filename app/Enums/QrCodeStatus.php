<?php

namespace App\Enums;

enum QrCodeStatus: string
{
    case Active = 'active';
    case Revoked = 'revoked';
}
