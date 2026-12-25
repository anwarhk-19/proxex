<?php

namespace App\Actions;

use App\Enums\PrintFileStatus;
use App\Enums\PrintOrderStatus;
use App\Models\PrintFile;
use App\Models\PrintOrder;
use App\Models\PrintSession;
use App\Ordering\CustomerSessions;
use App\Ordering\PriceCalculator;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class SubmitOrder
{
    public function __construct(
        private readonly PriceCalculator $prices,
        private readonly CustomerSessions $sessions,
    ) {}

    /** @param int $expectedTotal what the customer saw, so a price change is never a surprise */
    public function handle(PrintSession $session, int $expectedTotal): PrintOrder
    {
        [$order, $agreed] = DB::transaction(function () use ($session, $expectedTotal): array {
            $order = PrintOrder::query()->where('print_session_id', $session->id)
                ->where('status', PrintOrderStatus::Uploaded)->lockForUpdate()->first();
            $files = $order === null ? collect() : PrintFile::query()->where('print_order_id', $order->id)
                ->where('status', PrintFileStatus::Stored)->lockForUpdate()->get();

            if ($order === null || $files->isEmpty()) {
                throw ValidationException::withMessages(['order' => 'There is nothing to send. Add a file first.']);
            }

            if ($files->contains(fn (PrintFile $file) => ! $file->isAccessible())) {
                throw ValidationException::withMessages(['order' => 'One of your files has expired. Remove it or upload it again.']);
            }

            foreach ($order->items as $item) {
                $this->prices->priceItem($item);
                $item->save();
            }

            $this->prices->updateTotals($order);

            // Saved either way, so the page shows the new price for the customer to accept.
            if ($order->total_minor !== $expectedTotal) {
                return [$order, false];
            }

            // One deadline for the whole order: the earliest. This can shorten a file's life, never extend it.
            PrintFile::query()->whereKey($files->modelKeys())->update(['expires_at' => $files->min('expires_at')]);
            $order->forceFill(['status' => PrintOrderStatus::Pending, 'submitted_at' => now()])->save();
            $this->sessions->touch($session);

            return [$order, true];
        }, attempts: 3);

        if (! $agreed) {
            throw ValidationException::withMessages(['order' => 'The price has changed. Check the new total and send again.']);
        }

        return $order;
    }
}
