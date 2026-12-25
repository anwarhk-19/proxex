<?php

namespace Database\Factories;

use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Models\Payment;
use App\Models\PrintOrder;
use App\Models\Shop;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Payment> */
class PaymentFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'shop_id' => Shop::factory(),
            'print_order_id' => fn (array $row) => PrintOrder::factory()->state(['shop_id' => $row['shop_id']]),
            'method' => PaymentMethod::Cash,
            'status' => PaymentStatus::Pending,
            'amount_minor' => 1000,
            'currency' => 'INR',
        ];
    }
}
