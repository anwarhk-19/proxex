<?php

namespace Database\Seeders;

use App\Actions\IssueQrCode;
use App\Models\Shop;
use App\Models\User;
use Illuminate\Database\Seeder;
use RuntimeException;

/** A demo shop with a well-known password. It refuses to run outside development. */
class DatabaseSeeder extends Seeder
{
    public function run(IssueQrCode $issueQrCode): void
    {
        if (! app()->environment('local', 'testing')) {
            throw new RuntimeException('Demo data may only be seeded in a local or testing environment.');
        }

        $owner = User::factory()->create(['email' => 'shop@example.com']);
        $issueQrCode->handle($owner, Shop::factory()->for($owner, 'owner')->create(['name' => 'Demo Print Shop']));
    }
}
