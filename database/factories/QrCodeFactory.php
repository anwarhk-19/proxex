<?php

namespace Database\Factories;

use App\Enums\QrCodeStatus;
use App\Models\QrCode;
use App\Models\Shop;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<QrCode> */
class QrCodeFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'shop_id' => Shop::factory(),
            'status' => QrCodeStatus::Active,
        ];
    }

    public function revoked(): static
    {
        return $this->state(['status' => QrCodeStatus::Revoked, 'revoked_at' => now()]);
    }
}
