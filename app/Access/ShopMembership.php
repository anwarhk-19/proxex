<?php

namespace App\Access;

use App\Enums\EmployeePermission;
use App\Enums\ShopStatus;
use App\Enums\UserRole;
use App\Enums\UserStatus;
use App\Models\Shop;
use App\Models\ShopEmployee;
use App\Models\User;
use App\Tenancy\ShopContext;

/**
 * What a user may do in one shop. This is the only place that decides it.
 *
 * It is resolved from the database on every check, so deactivating an
 * employee or suspending an account takes effect on their next request.
 */
final readonly class ShopMembership
{
    private function __construct(
        public Shop $shop,
        public ?ShopEmployee $employee,
    ) {}

    /** Null when the user does not belong to the shop. The shop itself may be suspended. */
    public static function find(User $user, Shop $shop): ?self
    {
        if ($user->status !== UserStatus::Active) {
            return null;
        }

        if ($user->role === UserRole::ShopOwner) {
            return $shop->owner_id === $user->id ? new self($shop, null) : null;
        }

        if ($user->role !== UserRole::ShopEmployee) {
            return null;
        }

        $employee = app(ShopContext::class)->runFor($shop, fn () => ShopEmployee::query()
            ->where('user_id', $user->id)
            ->where('is_active', true)
            ->first());

        return $employee === null ? null : new self($shop, $employee);
    }

    /** The membership to use for authorization: none while the shop is suspended. */
    public static function active(User $user, Shop $shop): ?self
    {
        return $shop->status === ShopStatus::Suspended ? null : self::find($user, $shop);
    }

    public function isOwner(): bool
    {
        return $this->employee === null;
    }

    public function allows(EmployeePermission $permission): bool
    {
        return $this->employee === null || $this->employee->hasPermission($permission);
    }

    /** An employee tied to a branch only works with that branch's orders. */
    public function coversBranch(?int $branchId): bool
    {
        return $this->employee?->branch_id === null || $this->employee->branch_id === $branchId;
    }

    /** @return list<string> */
    public function permissions(): array
    {
        return array_values(array_map(
            fn (EmployeePermission $permission) => $permission->value,
            array_filter(EmployeePermission::cases(), $this->allows(...)),
        ));
    }
}
