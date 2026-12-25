<?php

namespace App\Enums;

/** Minutes a file may live when it is never printed. */
enum UnprintedExpiry: int
{
    case FifteenMinutes = 15;
    case ThirtyMinutes = 30;
    case SixtyMinutes = 60;
}
