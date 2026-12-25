<?php

namespace App\Actions;

use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Models\Payment;
use App\Models\PrintOrder;
use App\Models\User;
use App\Support\AuditLogger;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Staff confirm that a customer paid the whole order at the counter. The amount is always the order's own total. */
class RecordPayment
{
    public function __construct(private readonly AuditLogger $audit) {}

    public function handle(PrintOrder $order, User $user, PaymentMethod $method): void
    {
        DB::transaction(function () use ($order, $user, $method): void {
            // Locking the order keeps two people from recording the same payment.
            $order = PrintOrder::query()->lockForUpdate()->with('payments')->findOrFail($order->id);

            if (! $order->isPayable()) {
                throw ValidationException::withMessages(['payment' => 'This order is already paid, or can’t be paid any more.']);
            }

            $payment = new Payment;
            $payment->forceFill([
                'shop_id' => $order->shop_id,
                'print_order_id' => $order->id,
                'method' => $method,
                'status' => PaymentStatus::Paid,
                'amount_minor' => $order->total_minor,
                'currency' => $order->currency,
                'recorded_by' => $user->id,
                'paid_at' => now(),
            ])->save();
            $this->audit->record('payment.recorded', $user, $order->shop, $order, ['method' => $method->value, 'amount_minor' => $order->total_minor]);
        }, attempts: 3);
    }
}
