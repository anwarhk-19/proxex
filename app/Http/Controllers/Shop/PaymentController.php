<?php

namespace App\Http\Controllers\Shop;

use App\Actions\RecordPayment;
use App\Actions\RefundPayment;
use App\Enums\PaymentMethod;
use App\Enums\RefundReason;
use App\Models\Payment;
use App\Models\PrintOrder;
use App\Models\Shop;
use App\Models\User;
use App\Support\Money;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

/** Money taken and given back at the counter. */
class PaymentController
{
    public function store(Request $request, Shop $shop, PrintOrder $order, RecordPayment $record): RedirectResponse
    {
        Gate::authorize('recordPayments', $order);
        // Online payments are only ever confirmed by the payment provider, never by staff.
        $method = $request->validate(['method' => ['required', Rule::in([PaymentMethod::Cash->value, PaymentMethod::Upi->value])]])['method'];
        /** @var User $user */
        $user = $request->user();
        $record->handle($order, $user, PaymentMethod::from($method));

        return back()->with('notice', 'Payment recorded.');
    }

    public function refund(Request $request, Shop $shop, PrintOrder $order, Payment $payment, RefundPayment $refund): RedirectResponse
    {
        Gate::authorize('recordPayments', $order);
        // Money taken online has to go back through the provider.
        abort_if($payment->method === PaymentMethod::Online, 409);
        $data = $request->validate([
            'amount' => ['required', 'string', 'regex:'.Money::PATTERN],
            'refunded' => ['required', 'integer', 'min:0'],
            'reason' => ['required', Rule::enum(RefundReason::class)],
        ], ['amount.regex' => 'Enter an amount such as 20 or 20.50.', 'reason.required' => 'Choose a reason.']);
        /** @var User $user */
        $user = $request->user();
        $refund->handle($payment, $user, Money::toMinor($data['amount']), (int) $data['refunded'], RefundReason::from($data['reason']));

        return back()->with('notice', 'Refund recorded.');
    }
}
