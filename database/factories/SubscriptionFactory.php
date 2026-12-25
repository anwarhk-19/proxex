<?php

namespace Database\Factories;

use App\Enums\SubscriptionStatus;
use App\Models\Plan;
use App\Models\Shop;
use App\Models\Subscription;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Subscription> */
class SubscriptionFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'shop_id' => Shop::factory(),
            'plan_id' => Plan::factory(),
            'status' => SubscriptionStatus::Active,
            'price_minor' => 49900,
            'currency' => 'INR',
            'starts_at' => now(),
            'current_period_ends_at' => now()->addMonth(),
        ];
    }
}
