<?php

namespace App\Ordering;

use App\Enums\DeletionTrigger;
use App\Enums\PrintOrderStatus;
use App\Models\PrintFile;
use App\Models\PrintOrder;

/** What happens to an order when one of its files is deleted. */
class OrderFiles
{
    public function __construct(private readonly PriceCalculator $prices) {}

    /** Call inside a transaction, before the file is erased. */
    public function withdraw(PrintFile $file, DeletionTrigger $trigger): void
    {
        if ($file->print_order_id === null) {
            return;
        }

        $order = PrintOrder::query()->lockForUpdate()->findOrFail($file->print_order_id);

        match ($order->status) {
            PrintOrderStatus::Uploaded => $this->removeFromDraft($order, $file),
            PrintOrderStatus::Pending, PrintOrderStatus::Accepted => $this->removeFromSubmitted($order, $file, $trigger),
            // Printing has begun or the order is finished: the record of what was ordered stays as it is.
            default => null,
        };
    }

    private function removeFromDraft(PrintOrder $order, PrintFile $file): void
    {
        $order->items()->where('print_file_id', $file->id)->delete();

        if ($order->items()->exists()) {
            $this->prices->updateTotals($order);

            return;
        }

        // Never submitted and now empty: there is nothing worth keeping.
        PrintFile::query()->where('print_order_id', $order->id)->update(['print_order_id' => null]);
        $file->print_order_id = null;
        $file->syncOriginalAttribute('print_order_id');
        $order->delete();
    }

    private function removeFromSubmitted(PrintOrder $order, PrintFile $file, DeletionTrigger $trigger): void
    {
        if ($trigger !== DeletionTrigger::CustomerRequest) {
            // An order's files share one deadline, so the whole order has run out of time.
            $order->forceFill(['status' => PrintOrderStatus::Expired])->save();

            return;
        }

        if ($order->items()->where('print_file_id', '!=', $file->id)->doesntExist()) {
            $order->forceFill(['status' => PrintOrderStatus::Deleted, 'cancelled_at' => now()])->save();

            return;
        }

        $order->items()->where('print_file_id', $file->id)->delete();
        $this->prices->updateTotals($order);
    }
}
