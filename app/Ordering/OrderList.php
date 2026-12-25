<?php

namespace App\Ordering;

/** The two lists on the Orders page. Every sent order is in exactly one of them. */
enum OrderList: string
{
    case Waiting = 'waiting';
    case Done = 'done';
}
