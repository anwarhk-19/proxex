<?php

use App\Access\ShopMembership;
use App\Models\Shop;
use App\Models\ShopBranch;
use App\Models\User;
use App\Tenancy\ShopContext;
use Illuminate\Support\Facades\Broadcast;

/*
| Staff channels. Customers use Customer\LiveController, because they have a
| session cookie and no account.
*/

// Every order of the shop, so not for employees who are limited to one branch.
Broadcast::channel('shop.{shopId}', function (User $user, string $shopId): bool {
    $shop = Shop::query()->where('public_id', $shopId)->first();
    $membership = $shop === null ? null : ShopMembership::active($user, $shop);

    return $membership !== null && $membership->employee?->branch_id === null;
});

Broadcast::channel('shop.{shopId}.branch.{branchId}', function (User $user, string $shopId, string $branchId): bool {
    $shop = Shop::query()->where('public_id', $shopId)->first();

    if ($shop === null) {
        return false;
    }

    $branch = app(ShopContext::class)->runFor($shop, fn () => ShopBranch::query()->where('public_id', $branchId)->first());

    return $branch !== null && (ShopMembership::active($user, $shop)?->coversBranch($branch->id) ?? false);
});
