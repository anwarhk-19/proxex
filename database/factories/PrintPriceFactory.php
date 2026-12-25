<?php

namespace Database\Factories;

use App\Enums\ColorMode;
use App\Enums\PaperSize;
use App\Enums\Sides;
use App\Models\PrintPrice;
use App\Models\Shop;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<PrintPrice> */
class PrintPriceFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'shop_id' => Shop::factory(),
            'paper_size' => PaperSize::A4,
            'color_mode' => ColorMode::Bw,
            'sides' => Sides::Single,
            'price_per_page_minor' => 200,
            'is_available' => true,
        ];
    }
}
