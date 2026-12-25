<?php

namespace Database\Factories;

use App\Enums\ShopStatus;
use App\Models\Shop;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Shop> */
class ShopFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'owner_id' => User::factory(),
            'name' => fake()->company(),
            'slug' => fake()->unique()->slug(3),
            'email' => fake()->companyEmail(),
            'city' => fake()->city(),
            'country' => 'IN',
            'timezone' => 'Asia/Kolkata',
            'currency' => 'INR',
            'status' => ShopStatus::Active,
            'activated_at' => now(),
        ];
    }

    public function suspended(): static
    {
        return $this->state(['status' => ShopStatus::Suspended, 'suspended_at' => now()]);
    }
}
