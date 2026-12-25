<?php

namespace App\Ordering;

use App\Enums\ShopStatus;
use App\Models\PrintPrice;
use App\Models\PrintSetting;
use App\Models\Shop;
use App\Models\ShopBranch;
use App\Tenancy\ShopContext;

/** Whether a shop, or one of its branches, can take an order right now. */
class ShopAvailability
{
    public function __construct(private readonly ShopContext $context) {}

    public function isOpen(Shop $shop, ?int $branchId = null): bool
    {
        return $shop->status === ShopStatus::Active && $this->context->runFor($shop, fn (): bool => PrintSetting::query()->where('accepts_orders', true)->exists()
            && PrintPrice::query()->where('is_available', true)->exists()
            && ($branchId === null || ShopBranch::query()->whereKey($branchId)->where('is_active', true)->exists()));
    }
}
