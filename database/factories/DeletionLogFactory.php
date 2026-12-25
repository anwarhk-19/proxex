<?php

namespace Database\Factories;

use App\Enums\DeletionStatus;
use App\Enums\DeletionTrigger;
use App\Models\DeletionLog;
use App\Models\Shop;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/** @extends Factory<DeletionLog> */
class DeletionLogFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'shop_id' => Shop::factory(),
            'file_public_id' => (string) Str::ulid(),
            'trigger' => DeletionTrigger::UnprintedExpiry,
            'status' => DeletionStatus::Scheduled,
            'due_at' => now(),
        ];
    }
}
