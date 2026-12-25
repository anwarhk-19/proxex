<?php

namespace App\Policies;

use App\Models\PrintOrder;
use App\Models\Shop;
use App\Models\User;

class PrintOrderPolicy
{
    public function view(User $user, PrintOrder $order): bool
    {
        // Until the customer sends it, an order is nobody else's business.
        return $order->submitted_at !== null
            && (Shop::query()->find($order->shop_id)?->isOwnedBy($user) ?? false);
    }

    public function print(User $user, PrintOrder $order): bool
    {
        return $this->view($user, $order);
    }
}
