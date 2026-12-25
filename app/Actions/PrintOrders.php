<?php

namespace App\Actions;

use App\Enums\PrintFileStatus;
use App\Enums\PrintOrderStatus;
use App\Jobs\EraseDocument;
use App\Models\PrintFile;
use App\Models\PrintOrder;
use App\Models\PrivacySetting;
use App\Models\User;
use App\Support\AuditLogger;
use Closure;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** What the shop can do with an order: print it, say that it is printed, or cancel it. */
class PrintOrders
{
    public function __construct(private readonly AuditLogger $audit) {}

    /** Printing again is fine, and the files keep the deadline they had: printing never extends it. */
    public function start(PrintOrder $order, User $user): void
    {
        $this->change($order, [PrintOrderStatus::Pending, PrintOrderStatus::Printing], function (PrintOrder $order) use ($user): void {
            if ($order->files()->get()->filter(fn (PrintFile $file) => $file->isAccessible())->isEmpty()) {
                throw ValidationException::withMessages(['order' => 'The files of this order have been deleted.']);
            }

            if ($order->status === PrintOrderStatus::Pending) {
                $order->forceFill(['status' => PrintOrderStatus::Printing])->save();
                $this->audit->record('order.printing_started', $user, $order->shop, $order);
            }
        });
    }

    /**
     * The browser cannot tell us whether paper came out, so a person has to say so.
     * That starts the deletion countdown.
     */
    public function finish(PrintOrder $order, User $user): void
    {
        $this->change($order, [PrintOrderStatus::Printing], function (PrintOrder $order) use ($user): void {
            $order->forceFill(['status' => PrintOrderStatus::Completed, 'completed_at' => now()])->save();

            // Only later deadlines move. One that is already sooner stays.
            $deadline = PrivacySetting::current()->printedDeadline(now());
            $order->files()->where('expires_at', '>', $deadline)->update(['expires_at' => $deadline]);
            EraseDocument::atDeadline($order->files()->where('status', PrintFileStatus::Stored)->get(), $deadline);

            $this->audit->record('order.printed', $user, $order->shop, $order);
        });
    }

    /**
     * The shop loses access to the files at once, but nothing is deleted here: a shop
     * may never delete a customer's files. The customer or the deadline does that.
     */
    public function cancel(PrintOrder $order, User $user): void
    {
        $this->change($order, [PrintOrderStatus::Pending, PrintOrderStatus::Printing], function (PrintOrder $order) use ($user): void {
            $order->forceFill(['status' => PrintOrderStatus::Cancelled, 'cancelled_at' => now()])->save();
            $this->audit->record('order.cancelled', $user, $order->shop, $order);
        });
    }

    /**
     * @param  list<PrintOrderStatus>  $from
     * @param  Closure(PrintOrder): void  $change
     */
    private function change(PrintOrder $order, array $from, Closure $change): void
    {
        DB::transaction(function () use ($order, $from, $change): void {
            $order = PrintOrder::query()->lockForUpdate()->findOrFail($order->id);

            if (! in_array($order->status, $from, true)) {
                throw ValidationException::withMessages(['order' => 'This order has changed in the meantime. Check its status and try again.']);
            }

            $change($order);
        }, attempts: 3);
    }
}
