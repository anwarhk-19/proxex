<?php

namespace App\Actions;

use App\Enums\PrintJobStatus;
use App\Enums\PrintOrderStatus;
use App\Models\Printer;
use App\Models\PrintFile;
use App\Models\PrintJob;
use App\Models\PrintOrder;
use App\Models\User;
use App\Support\AuditLogger;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Opens a printing attempt. The files keep the deadline they had: printing never extends it. */
class StartPrinting
{
    public function __construct(private readonly AuditLogger $audit) {}

    public function handle(PrintOrder $order, User $operator, ?Printer $printer = null): PrintJob
    {
        return DB::transaction(function () use ($order, $operator, $printer): PrintJob {
            $order = PrintOrder::query()->lockForUpdate()->findOrFail($order->id);

            if ($order->status === PrintOrderStatus::Printing) {
                throw ValidationException::withMessages(['order' => 'Someone has already started printing this order.']);
            }

            if (! in_array($order->status, [PrintOrderStatus::Pending, PrintOrderStatus::Accepted, PrintOrderStatus::Failed], true)) {
                throw ValidationException::withMessages(['order' => 'This order can no longer be printed.']);
            }

            if ($order->files()->get()->filter(fn (PrintFile $file) => $file->isAccessible())->isEmpty()) {
                throw ValidationException::withMessages(['order' => 'The files of this order have been deleted.']);
            }

            $job = new PrintJob;
            $job->forceFill([
                'shop_id' => $order->shop_id,
                'print_order_id' => $order->id,
                'printer_id' => $printer?->id,
                'operator_id' => $operator->id,
                'status' => PrintJobStatus::Printing,
                'started_at' => now(),
            ])->save();

            $order->forceFill(['status' => PrintOrderStatus::Printing, 'accepted_at' => $order->accepted_at ?? now()])->save();
            $this->audit->record('order.printing_started', $operator, $order->shop, $order);

            return $job;
        }, attempts: 3);
    }
}
