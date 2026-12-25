<?php

namespace App\Http\Controllers\Admin;

use App\Enums\ShopStatus;
use App\Models\PrivacySetting;
use App\Models\Shop;
use Inertia\Inertia;
use Inertia\Response;

class HomeController
{
    public function __invoke(): Response
    {
        $counts = Shop::query()->toBase()->selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status');
        $policy = PrivacySetting::current();

        return Inertia::render('Admin/Home', [
            'shops' => [
                'total' => (int) $counts->sum(),
                'active' => (int) ($counts[ShopStatus::Active->value] ?? 0),
                'suspended' => (int) ($counts[ShopStatus::Suspended->value] ?? 0),
            ],
            'retention' => [
                'afterPrint' => $policy->after_print_minutes->value,
                'unprinted' => $policy->unprinted_minutes->value,
            ],
        ]);
    }
}
