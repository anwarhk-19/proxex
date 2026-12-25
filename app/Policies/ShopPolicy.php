<?php

namespace App\Policies;

use App\Access\ShopMembership;
use App\Models\Shop;
use App\Models\User;

class ShopPolicy
{
    /** The shop's name, address and branding are the owner's to change, not an employee's. */
    public function updateProfile(User $user, Shop $shop): bool
    {
        return ShopMembership::active($user, $shop)?->isOwner() ?? false;
    }
}
