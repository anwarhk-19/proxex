<?php

namespace App\Policies;

use App\Access\ShopMembership;
use App\Enums\EmployeePermission;
use App\Models\Shop;
use App\Models\ShopEmployee;
use App\Models\User;

/** Managing staff must never let someone gain more than they already have. */
class ShopEmployeePolicy
{
    public function viewAny(User $user, Shop $shop): bool
    {
        return $this->manager($user, $shop) !== null;
    }

    public function create(User $user, Shop $shop): bool
    {
        return $this->manager($user, $shop) !== null;
    }

    public function update(User $user, ShopEmployee $employee): bool
    {
        $shop = Shop::query()->find($employee->shop_id);
        $manager = $shop === null ? null : $this->manager($user, $shop);

        if ($manager === null || $employee->user_id === $user->id) {
            return false;
        }

        return $employee->permissions->every(fn (EmployeePermission $held) => self::mayGrant($manager, $held));
    }

    /** Only the owner can appoint someone who manages employees. */
    public static function mayGrant(ShopMembership $manager, EmployeePermission $permission): bool
    {
        return $manager->isOwner()
            || ($permission !== EmployeePermission::ManageEmployees && $manager->allows($permission));
    }

    private function manager(User $user, Shop $shop): ?ShopMembership
    {
        $membership = ShopMembership::active($user, $shop);

        return $membership?->allows(EmployeePermission::ManageEmployees) ? $membership : null;
    }
}
