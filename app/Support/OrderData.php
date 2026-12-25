<?php

namespace App\Support;

use App\Enums\PrintFileStatus;
use App\Enums\PrintOrderStatus;
use App\Models\PrintFile;
use App\Models\PrintOrder;
use App\Models\PrintOrderItem;

/** An order as the customer's page and the shop's page show it. Load `items.file` and `payments` first. */
class OrderData
{
    /**
     * Load `branch` too. After cancelling, staff can no longer open the files or see their names.
     *
     * @return array<string, mixed>
     */
    public static function forShop(PrintOrder $order): array
    {
        return [
            'id' => $order->public_id,
            ...self::present($order, withFiles: $order->status !== PrintOrderStatus::Cancelled),
            'branch' => $order->branch?->name,
            'sessionReference' => $order->session_reference,
            'submittedAt' => $order->submitted_at?->toIso8601String(),
        ];
    }

    /** @return array<string, mixed> */
    public static function present(PrintOrder $order, bool $withFiles = true): array
    {
        $files = $order->items->map->file->filter(fn (?PrintFile $file) => $withFiles && $file?->isAccessible());

        return [
            'reference' => $order->reference,
            'status' => $order->status->value,
            'subtotal' => $order->subtotal_minor,
            'fee' => $order->service_fee_minor,
            'tax' => $order->tax_minor,
            'total' => $order->total_minor,
            'payment' => $order->paymentState(),
            'isPayable' => $order->isPayable(),
            'deadline' => $files->min('expires_at')?->toIso8601String(),
            'items' => $order->items->map(function (PrintOrderItem $item) use ($withFiles): array {
                $file = $withFiles && $item->file?->isAccessible() ? $item->file : null;

                return [
                    'key' => $item->public_id,
                    // Null once the file is deleted or past its deadline.
                    'fileId' => $file?->public_id,
                    'name' => $file?->original_name,
                    // False while a file nobody can open is still waiting to be removed from the disk.
                    'isErased' => $item->file === null || $item->file->status === PrintFileStatus::Deleted,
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
