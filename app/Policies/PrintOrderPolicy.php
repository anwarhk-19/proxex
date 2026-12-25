<?php

namespace App\Policies;

use App\Access\ShopMembership;
use App\Enums\EmployeePermission;
use App\Models\PrintOrder;
use App\Models\Shop;
use App\Models\User;

class PrintOrderPolicy
{
    public function viewAny(User $user, Shop $shop): bool
    {
        return ShopMembership::active($user, $shop) !== null;
    }

    public function view(User $user, PrintOrder $order): bool
    {
        return $this->membership($user, $order) !== null;
    }

    public function print(User $user, PrintOrder $order): bool
    {
        return $this->membership($user, $order) !== null;
    }

    public function updateStatus(User $user, PrintOrder $order): bool
    {
        return $this->membership($user, $order)?->allows(EmployeePermission::UpdateOrderStatus) ?? false;
    }

    public function recordPayments(User $user, PrintOrder $order): bool
    {
        return $this->membership($user, $order)?->allows(EmployeePermission::RecordPayments) ?? false;
    }

    private function membership(User $user, PrintOrder $order): ?ShopMembership
    {
        // Until the customer sends it, an order is nobody else's business.
        if ($order->submitted_at === null) {
            return null;
        }

        $shop = Shop::query()->find($order->shop_id);
        $membership = $shop === null ? null : ShopMembership::active($user, $shop);

        return $membership?->coversBranch($order->branch_id) ? $membership : null;
    }
}
