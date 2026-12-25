<?php

namespace Database\Factories;

use App\Enums\EmployeePermission;
use App\Models\Shop;
use App\Models\ShopEmployee;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<ShopEmployee> */
class ShopEmployeeFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'shop_id' => Shop::factory(),
            'user_id' => User::factory()->employee(),
            'permissions' => [],
            'is_active' => true,
        ];
    }

    public function allowedTo(EmployeePermission ...$permissions): static
    {
        return $this->state(['permissions' => $permissions]);
    }
}
