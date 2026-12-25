<?php

namespace App\Enums;

/** Minutes a file may live after the operator confirms printing. */
enum AfterPrintRetention: int
{
    case OneMinute = 1;
    case TwoMinutes = 2;
}
