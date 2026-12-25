<?php

namespace Database\Factories;

use App\Enums\PrintJobStatus;
use App\Models\PrintJob;
use App\Models\PrintOrder;
use App\Models\Shop;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<PrintJob> */
class PrintJobFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'shop_id' => Shop::factory(),
            'print_order_id' => fn (array $row) => PrintOrder::factory()->state(['shop_id' => $row['shop_id']]),
            'operator_id' => User::factory(),
            'status' => PrintJobStatus::Printing,
            'started_at' => now(),
        ];
    }
}
