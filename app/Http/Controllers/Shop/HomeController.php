<?php

namespace App\Http\Controllers\Shop;

use App\Access\ShopMembership;
use App\Enums\EmployeePermission;
use App\Models\PrintOrder;
use App\Models\PrivacySetting;
use App\Models\Shop;
use App\Models\User;
use App\Ordering\OrderList;
use App\Ordering\ShopAvailability;
use App\Ordering\ShopOrders;
use App\Support\OrderData;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class HomeController
{
    public function __invoke(Request $request, Shop $shop, ShopAvailability $availability): Response
    {
        /** @var User $user */
        $user = $request->user();
        $membership = ShopMembership::active($user, $shop) ?? abort(403);
        $orders = new ShopOrders($membership);
        $policy = PrivacySetting::current();

        return Inertia::render('Shop/Home', [
            'currency' => $shop->currency,
            'closedBecause' => fn () => $availability->closedBecause($shop),
            'counts' => $orders->openCounts(...),
            'today' => fn () => $orders->today($shop),
            'revenue' => fn () => $membership->allows(EmployeePermission::ViewReports) ? $orders->revenue($shop) : null,
            'next' => fn () => $orders->in(OrderList::Open)->with(['branch', 'items.file', 'payments'])->oldest('submitted_at')->limit(5)->get()
                ->map(fn (PrintOrder $order) => OrderData::forShop($order)),
            'retention' => [
                'afterPrint' => $policy->after_print_minutes->value,
                'unprinted' => $policy->unprinted_minutes->value,
            ],
        ]);
    }
}
