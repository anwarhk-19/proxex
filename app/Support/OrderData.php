<?php

namespace App\Support;

use App\Models\PrintFile;
use App\Models\PrintOrder;
use App\Models\PrintOrderItem;

/** An order as the customer's page and the shop's page show it. Load `items.file` first. */
class OrderData
{
    /** @return array<string, mixed> */
    public static function present(PrintOrder $order): array
    {
        $files = $order->items->map->file->filter(fn (?PrintFile $file) => $file?->isAccessible());

        return [
            'reference' => $order->reference,
            'status' => $order->status->value,
            'subtotal' => $order->subtotal_minor,
            'fee' => $order->service_fee_minor,
            'tax' => $order->tax_minor,
            'total' => $order->total_minor,
            'deadline' => $files->min('expires_at')?->toIso8601String(),
            'items' => $order->items->map(function (PrintOrderItem $item): array {
                $file = $item->file?->isAccessible() ? $item->file : null;

                return [
                    'key' => $item->public_id,
                    // Null once the file is deleted or past its deadline.
                    'fileId' => $file?->public_id,
                    'name' => $file?->original_name,
                    'format' => $item->format->value,
                    'pageCount' => $item->page_count,
                    'expiresAt' => $file?->expires_at->toIso8601String(),
                    'amount' => $item->amount_minor,
                    'options' => [
                        'paper_size' => $item->paper_size->value,
                        'color_mode' => $item->color_mode->value,
                        'orientation' => $item->orientation->value,
                        'sides' => $item->sides->value,
                        'copies' => $item->copies,
                        'page_selection' => $item->page_selection,
                    ],
                ];
            }),
        ];
    }
}
