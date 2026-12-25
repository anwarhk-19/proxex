<?php

namespace App\Enums;

/** Why a file was deleted. There is deliberately no shop-initiated trigger. */
enum DeletionTrigger: string
{
    case CustomerRequest = 'customer_request';
    case RetentionAfterPrint = 'retention_after_print';
    case UnprintedExpiry = 'unprinted_expiry';
    case OrderCancelled = 'order_cancelled';
    case SessionEnded = 'session_ended';
}
