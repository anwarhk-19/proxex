<?php

namespace Database\Factories;

use App\Enums\PaperSize;
use App\Models\Printer;
use App\Models\Shop;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Printer> */
class PrinterFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'shop_id' => Shop::factory(),
            'name' => 'Front desk',
            'supports_color' => true,
            'supports_duplex' => true,
            'paper_sizes' => [PaperSize::A4],
            'is_default' => false,
            'is_active' => true,
        ];
    }
}
