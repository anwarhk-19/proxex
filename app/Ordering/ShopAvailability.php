<?php

namespace App\Ordering;

use App\Billing\PlanLimits;
use App\Enums\ShopStatus;
use App\Models\PlatformSetting;
use App\Models\PrintPrice;
use App\Models\PrintSetting;
use App\Models\Shop;
use App\Models\ShopBranch;
use App\Tenancy\ShopContext;

/** Whether a shop, or one of its branches, can take an order right now. */
class ShopAvailability
{
    public function __construct(private readonly ShopContext $context, private readonly PlanLimits $limits) {}

    public function isOpen(Shop $shop, ?int $branchId = null): bool
    {
        return $this->closedBecause($shop, $branchId) === null;
    }

    /** For the shop's own staff. Customers are only told that the shop takes no orders. */
    public function closedBecause(Shop $shop, ?int $branchId = null): ?string
    {
        return $this->context->runFor($shop, fn (): ?string => match (true) {
            $shop->status !== ShopStatus::Active => 'The shop is not active yet.',
            PlatformSetting::current()->orders_paused => 'New orders are paused on the whole platform for a while.',
            PrintSetting::query()->where('accepts_orders', true)->doesntExist() => 'Taking orders is switched off under Pricing.',
            PrintPrice::query()->where('is_available', true)->doesntExist() => 'The shop has no prices yet. Add at least one under Pricing.',
            $branchId !== null && ShopBranch::query()->whereKey($branchId)->where('is_active', true)->doesntExist() => 'This branch is closed.',
            default => $this->limits->reasonToStopOrders($shop),
        });
    }
}
