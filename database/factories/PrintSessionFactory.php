<?php

namespace Database\Factories;

use App\Enums\PrintSessionStatus;
use App\Enums\QrCodeStatus;
use App\Models\PrintSession;
use App\Models\QrCode;
use App\Models\Shop;
use App\Support\SecureToken;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<PrintSession> */
class PrintSessionFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'shop_id' => Shop::factory(),
            'qr_code_id' => fn (array $row) => QrCode::query()
                ->where('shop_id', $row['shop_id'])->where('status', QrCodeStatus::Active)->value('id')
                ?? QrCode::factory()->state(['shop_id' => $row['shop_id']]),
            'token_hash' => SecureToken::hash(SecureToken::forCustomerSession()),
            'status' => PrintSessionStatus::Active,
            'expires_at' => now()->addMinutes(30),
        ];
    }
}
