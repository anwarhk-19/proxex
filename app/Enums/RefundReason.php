<?php

namespace App\Enums;

/** A fixed list and not free text, so nobody writes a customer's details into a permanent record. */
enum RefundReason: string
{
    case Cancelled = 'cancelled';
    case PoorPrint = 'poor_print';
    case WrongAmount = 'wrong_amount';
    case Other = 'other';

    public function label(): string
    {
        return match ($this) {
            self::Cancelled => 'Order cancelled',
            self::PoorPrint => 'Problem with the print',
            self::WrongAmount => 'Recorded by mistake',
            self::Other => 'Other',
        };
    }
}
