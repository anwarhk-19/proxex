<?php

namespace App\Support;

/** Converts between whole paise and what people type. No floating point is involved. */
final class Money
{
    /** Accepts up to two decimals, such as "2", "2.5" or "2.50". */
    public const PATTERN = '/^\d{1,6}(\.\d{1,2})?$/';

    public static function toMinor(string $amount): int
    {
        [$whole, $part] = explode('.', $amount) + [1 => ''];

        return (int) $whole * 100 + (int) str_pad($part, 2, '0');
    }

    public static function toDecimal(int $minor): string
    {
        return sprintf('%d.%02d', intdiv($minor, 100), $minor % 100);
    }
}
