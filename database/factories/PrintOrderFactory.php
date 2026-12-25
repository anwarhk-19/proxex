<?php

namespace Database\Factories;

use App\Enums\PrintOrderStatus;
use App\Models\PrintOrder;
use App\Models\Shop;
use App\Support\SecureToken;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<PrintOrder> */
class PrintOrderFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'shop_id' => Shop::factory(),
            'session_reference' => SecureToken::reference('CS'),
            'status' => PrintOrderStatus::Pending,
            'currency' => 'INR',
            'submitted_at' => now(),
        ];
    }
}
