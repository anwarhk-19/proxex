<?php

namespace Database\Factories;

use App\Enums\DocumentFormat;
use App\Enums\PrintFileStatus;
use App\Models\PrintFile;
use App\Models\PrintSession;
use App\Models\Shop;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/** @extends Factory<PrintFile> */
class PrintFileFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'shop_id' => Shop::factory(),
            'print_session_id' => fn (array $row) => PrintSession::factory()->state(['shop_id' => $row['shop_id']]),
            'original_name' => 'document.pdf',
            'storage_key' => Str::random(40),
            'encryption_key' => base64_encode(random_bytes(32)),
            'format' => DocumentFormat::Pdf,
            'size_bytes' => 1024,
            'page_count' => 1,
            'status' => PrintFileStatus::Stored,
            'expires_at' => now()->addMinutes(30),
        ];
    }
}
