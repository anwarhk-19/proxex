<?php

namespace App\Ordering;

use App\Models\PrintOrder;
use App\Models\PrintOrderItem;
use App\Models\PrintPrice;
use App\Models\PrintSetting;
use Illuminate\Validation\ValidationException;

/**
 * Every amount a customer sees or a shop charges comes from here. Amounts are
 * whole paise, so nothing is lost to rounding. Requires the shop's context.
 */
class PriceCalculator
{
    /** Looks the price up again. Only for orders that are not submitted yet. */
    public function priceItem(PrintOrderItem $item): void
    {
        $price = PrintPrice::query()->where('is_available', true)
            ->where('paper_size', $item->paper_size)
            ->where('color_mode', $item->color_mode)
            ->where('sides', $item->sides)
            ->first();

        if ($price === null) {
            throw ValidationException::withMessages(['options' => 'The shop does not offer this combination. Choose another.']);
        }

        $item->unit_price_minor = $price->price_per_page_minor;
        $item->amount_minor = $price->price_per_page_minor * $item->pages_to_print * $item->copies;
        $this->ensureReasonable($item->amount_minor);
    }

    /** Adds up the items as they are priced now. */
    public function updateTotals(PrintOrder $order): void
    {
        $settings = PrintSetting::query()->firstOrFail();
        $subtotal = (int) $order->items()->sum('amount_minor');
        // The fee also covers the gap to the shop's minimum order.
        $fee = max($settings->service_fee_minor, $settings->minimum_order_minor - $subtotal);
        // Half a paisa and above rounds up.
        $tax = intdiv(($subtotal + $fee) * $settings->tax_rate_bps + 5000, 10000);
        $this->ensureReasonable($subtotal + $fee + $tax);

        $order->forceFill([
            'subtotal_minor' => $subtotal,
            'service_fee_minor' => $fee,
            'tax_minor' => $tax,
            'total_minor' => $subtotal + $fee + $tax,
        ])->save();
    }

    private function ensureReasonable(int $amount): void
    {
        if ($amount > (int) config('proxex.max_order_minor')) {
            throw ValidationException::withMessages(['options' => 'This order is too large to place online. Please ask at the counter.']);
        }
    }
}
