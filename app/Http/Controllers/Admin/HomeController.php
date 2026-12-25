<?php

namespace App\Http\Controllers\Admin;

use App\Documents\DeletionMonitor;
use App\Enums\SubscriptionStatus;
use App\Models\PlatformSetting;
use App\Models\Subscription;
use App\Platform\PlatformStats;
use App\Tenancy\ShopContext;
use Inertia\Inertia;
use Inertia\Response;

class HomeController
{
    public function __invoke(ShopContext $context, DeletionMonitor $deletions): Response
    {
        $settings = PlatformSetting::current();
        $stats = new PlatformStats($settings);

        return Inertia::render('Admin/Home', [
            'currency' => $settings->currency,
            'ordersPaused' => $settings->orders_paused,
            'deletionIsHealthy' => $deletions->isHealthy(),
            ...$context->runPlatformWide(fn (): array => [
                'shops' => $stats->shops(),
                'totalOrders' => $stats->totalOrders(),
                'ordersPerDay' => $stats->ordersPerDay(),
                'printedValue' => $stats->printedValuePerMonth(),
                'recurringRevenue' => $stats->recurringRevenue(),
                'busiest' => $stats->busiestShops(),
                'pastDue' => Subscription::query()->where('status', SubscriptionStatus::PastDue)->count(),
            ]),
        ]);
    }
}
