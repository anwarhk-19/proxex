<?php

namespace App\Billing;

use App\Models\PlatformSetting;
use App\Models\PrintOrder;
use App\Models\Shop;
use App\Models\ShopBranch;
use App\Models\ShopEmployee;
use App\Models\Subscription;
use App\Tenancy\ShopContext;
use Illuminate\Validation\ValidationException;

/**
 * What a shop's subscription allows.
 *
 * Limits only ever stop something new. Nothing a shop already has is taken
 * away, and customers can always reach and delete the files they sent.
 */
class PlanLimits
{
    public function __construct(private readonly ShopContext $context) {}

    /** The shop's running subscription. Its dates decide, whether or not the scheduler has run. */
    public function subscription(Shop $shop): ?Subscription
    {
        $subscription = $this->context->runFor($shop, fn () => Subscription::query()->live()->with('plan')->first());
        $endsAt = $subscription?->current_period_ends_at->addDays(PlatformSetting::current()->grace_days);

        return $endsAt?->isFuture() ? $subscription : null;
    }

    /** Why the shop's subscription stops new orders, or null when it does not. */
    public function reasonToStopOrders(Shop $shop): ?string
    {
        $subscription = $this->subscription($shop);

        if ($subscription === null) {
            return PlatformSetting::current()->subscription_required ? 'The shop needs a subscription.' : null;
        }

        $limit = $subscription->plan->max_orders_per_month;

        return $limit !== null && $this->ordersThisMonth($shop) >= $limit
            ? "The shop has reached its plan’s monthly order limit ({$limit})."
            : null;
    }

    /** Call inside a transaction. $field is the form field that shows the message. */
    public function ensureRoomForBranch(Shop $shop, string $field = 'plan'): void
    {
        $this->ensureRoom($shop, 'max_branches', fn () => ShopBranch::query()->where('is_active', true)->count(), 'branches', $field);
    }

    /** Call inside a transaction. $field is the form field that shows the message. */
    public function ensureRoomForEmployee(Shop $shop, string $field = 'plan'): void
    {
        $this->ensureRoom($shop, 'max_employees', fn () => ShopEmployee::query()->where('is_active', true)->count(), 'employees', $field);
    }

    /** @return list<array{label: string, used: int, limit: ?int}> */
    public function usage(Shop $shop): array
    {
        $plan = $this->subscription($shop)?->plan;

        return $this->context->runFor($shop, fn () => [
            ['label' => 'Branches', 'used' => ShopBranch::query()->where('is_active', true)->count(), 'limit' => $plan?->max_branches],
            ['label' => 'Employees', 'used' => ShopEmployee::query()->where('is_active', true)->count(), 'limit' => $plan?->max_employees],
            ['label' => 'Orders this month', 'used' => $this->ordersThisMonth($shop), 'limit' => $plan?->max_orders_per_month],
        ]);
    }

    /** @param callable(): int $count */
    private function ensureRoom(Shop $shop, string $column, callable $count, string $things, string $field): void
    {
        // Locking the shop keeps two requests from both taking the last place.
        Shop::query()->lockForUpdate()->findOrFail($shop->id);
        $limit = $this->subscription($shop)?->plan->getAttribute($column);

        if ($limit !== null && $this->context->runFor($shop, $count(...)) >= $limit) {
            throw ValidationException::withMessages([$field => "This shop’s plan allows {$limit} active {$things}. Choose a larger plan to add more."]);
        }
    }

    private function ordersThisMonth(Shop $shop): int
    {
        return $this->context->runFor($shop, fn () => PrintOrder::query()
            ->where('submitted_at', '>=', now($shop->timezone)->startOfMonth()->utc())->count());
    }
}
