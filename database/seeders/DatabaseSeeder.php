<?php

namespace Database\Seeders;

use App\Enums\ColorMode;
use App\Enums\PaperSize;
use App\Enums\Sides;
use App\Models\Plan;
use App\Models\PrintPrice;
use App\Models\PrintSetting;
use App\Models\QrCode;
use App\Models\Shop;
use App\Models\ShopBranch;
use App\Models\ShopEmployee;
use App\Models\Subscription;
use App\Models\User;
use App\Tenancy\ShopContext;
use Illuminate\Database\Seeder;
use RuntimeException;

/** Demo data with well-known passwords. It refuses to run outside development. */
class DatabaseSeeder extends Seeder
{
    public function run(ShopContext $context): void
    {
        if (! app()->environment('local', 'testing')) {
            throw new RuntimeException('Demo data may only be seeded in a local or testing environment.');
        }

        User::factory()->masterAdmin()->create(['name' => 'Demo Admin', 'email' => 'admin@example.com']);
        $owner = User::factory()->create(['name' => 'Demo Owner', 'email' => 'owner@example.com']);
        $employee = User::factory()->employee()->create(['name' => 'Demo Employee', 'email' => 'employee@example.com']);

        $shop = Shop::factory()->for($owner, 'owner')->create(['name' => 'Demo Print Shop', 'slug' => 'demo-print-shop']);
        $plan = Plan::factory()->create(['code' => 'demo', 'name' => 'Demo']);

        $context->runFor($shop, function () use ($shop, $employee, $plan): void {
            ShopBranch::factory()->for($shop)->create(['name' => 'Main branch', 'code' => 'MAIN', 'is_primary' => true]);
            ShopEmployee::factory()->for($shop)->for($employee)->create();
            QrCode::factory()->for($shop)->create();
            PrintSetting::factory()->for($shop)->create();
            Subscription::factory()->for($shop)->for($plan)->create();

            foreach (PaperSize::cases() as $paper) {
                foreach (ColorMode::cases() as $color) {
                    foreach (Sides::cases() as $sides) {
                        PrintPrice::factory()->for($shop)->create([
                            'paper_size' => $paper,
                            'color_mode' => $color,
                            'sides' => $sides,
                            'price_per_page_minor' => ($color === ColorMode::Color ? 1000 : 200) * ($paper === PaperSize::A3 ? 2 : 1),
                        ]);
                    }
                }
            }
        });
    }
}
