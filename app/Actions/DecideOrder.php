<?php

namespace App\Actions;

use App\Enums\PrintOrderStatus;
use App\Models\PrintOrder;
use App\Models\User;
use App\Support\AuditLogger;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Staff accept an order, or cancel it. */
class DecideOrder
{
    public function __construct(private readonly AuditLogger $audit) {}

    public function accept(PrintOrder $order, User $user): void
    {
        $this->change($order, $user, 'order.accepted', [PrintOrderStatus::Pending], [
            'status' => PrintOrderStatus::Accepted, 'accepted_at' => now(),
        ]);
    }

    /**
     * Staff lose access to the files at once, but nothing is deleted here: a shop
     * may never delete a customer's files. The customer or the deadline does that.
     */
    public function cancel(PrintOrder $order, User $user): void
    {
        $this->change($order, $user, 'order.cancelled', [PrintOrderStatus::Pending, PrintOrderStatus::Accepted, PrintOrderStatus::Failed], [
            'status' => PrintOrderStatus::Cancelled, 'cancelled_at' => now(),
        ]);
    }

    /**
     * @param  list<PrintOrderStatus>  $from
     * @param  array<string, mixed>  $values
     */
    private function change(PrintOrder $order, User $user, string $action, array $from, array $values): void
    {
        DB::transaction(function () use ($order, $user, $action, $from, $values): void {
            $order = PrintOrder::query()->lockForUpdate()->findOrFail($order->id);

            if (! in_array($order->status, $from, true)) {
                throw ValidationException::withMessages(['order' => 'This order has changed in the meantime. Check its status and try again.']);
            }

            $order->forceFill($values)->save();
            $this->audit->record($action, $user, $order->shop, $order);
        }, attempts: 3);
    }
}
