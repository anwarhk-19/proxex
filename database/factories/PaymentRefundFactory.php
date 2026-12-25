<?php

namespace Database\Factories;

use App\Enums\RefundStatus;
use App\Models\Payment;
use App\Models\PaymentRefund;
use App\Models\Shop;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<PaymentRefund> */
class PaymentRefundFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'shop_id' => Shop::factory(),
            'payment_id' => fn (array $row) => Payment::factory()->state(['shop_id' => $row['shop_id']]),
            'status' => RefundStatus::Pending,
            'amount_minor' => 100,
        ];
    }
}
