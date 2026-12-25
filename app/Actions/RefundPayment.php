<?php

namespace App\Actions;

use App\Enums\PaymentStatus;
use App\Enums\RefundReason;
use App\Enums\RefundStatus;
use App\Models\Payment;
use App\Models\PaymentRefund;
use App\Models\User;
use App\Support\AuditLogger;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Staff record money they gave back at the counter, in one go or in parts. */
class RefundPayment
{
    public function __construct(private readonly AuditLogger $audit) {}

    /** @param int $alreadyRefunded what the person saw, so sending the form twice cannot refund twice */
    public function handle(Payment $payment, User $user, int $amount, int $alreadyRefunded, RefundReason $reason): void
    {
        DB::transaction(function () use ($payment, $user, $amount, $alreadyRefunded, $reason): void {
            $payment = Payment::query()->lockForUpdate()->with('order')->findOrFail($payment->id);

            if ($payment->refunded_minor !== $alreadyRefunded || ! in_array($payment->status, [PaymentStatus::Paid, PaymentStatus::PartiallyRefunded], true)) {
                throw ValidationException::withMessages(['amount' => 'This payment has changed in the meantime. Check it and try again.']);
            }

            if ($amount < 1 || $amount > $payment->amount_minor - $payment->refunded_minor) {
                throw ValidationException::withMessages(['amount' => 'Enter an amount no larger than what is left of the payment.']);
            }

            $refund = new PaymentRefund;
            $refund->forceFill([
                'shop_id' => $payment->shop_id,
                'payment_id' => $payment->id,
                'status' => RefundStatus::Completed,
                'amount_minor' => $amount,
                'reason' => $reason->value,
                'recorded_by' => $user->id,
                'completed_at' => now(),
            ])->save();

            $refunded = $payment->refunded_minor + $amount;
            $payment->forceFill([
                'refunded_minor' => $refunded,
                'status' => $refunded === $payment->amount_minor ? PaymentStatus::Refunded : PaymentStatus::PartiallyRefunded,
            ])->save();
            $this->audit->record('payment.refunded', $user, $payment->shop, $payment->order, ['amount_minor' => $amount, 'reason' => $reason->value]);
        }, attempts: 3);
    }
}
