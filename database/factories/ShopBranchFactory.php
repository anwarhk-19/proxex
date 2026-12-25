<?php

namespace Database\Factories;

use App\Models\Shop;
use App\Models\ShopBranch;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<ShopBranch> */
class ShopBranchFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'shop_id' => Shop::factory(),
            'name' => fake()->city(),
            'code' => fake()->unique()->bothify('BR-####'),
            'is_primary' => false,
            'is_active' => true,
        ];
    }
}
