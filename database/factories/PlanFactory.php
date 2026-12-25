<?php

namespace Database\Factories;

use App\Enums\BillingInterval;
use App\Models\Plan;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Plan> */
class PlanFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'code' => fake()->unique()->slug(2),
            'name' => 'Starter',
            'billing_interval' => BillingInterval::Monthly,
            'price_minor' => 49900,
            'currency' => 'INR',
            'is_active' => true,
        ];
    }
}
