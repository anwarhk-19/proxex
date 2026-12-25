<?php

namespace Database\Factories;

use App\Enums\DocumentFormat;
use App\Models\PrintOrder;
use App\Models\PrintOrderItem;
use App\Models\Shop;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<PrintOrderItem> */
class PrintOrderItemFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'shop_id' => Shop::factory(),
            'print_order_id' => fn (array $row) => PrintOrder::factory()->state(['shop_id' => $row['shop_id']]),
            'position' => 1,
            'format' => DocumentFormat::Pdf,
            'page_count' => 1,
            'pages_to_print' => 1,
            'copies' => 1,
        ];
    }
}
