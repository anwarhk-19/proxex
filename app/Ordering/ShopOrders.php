<?php

namespace App\Ordering;

use App\Access\ShopMembership;
use App\Enums\PrintOrderStatus;
use App\Models\PrintOrder;
use App\Models\Shop;
use Illuminate\Database\Eloquent\Builder;

/** The sent orders a member of staff may see, and the numbers made from them. Requires the shop's context. */
final readonly class ShopOrders
{
    public function __construct(private ShopMembership $membership) {}

    /** @return Builder<PrintOrder> */
    public function query(): Builder
    {
        $branchId = $this->membership->employee?->branch_id;

        return PrintOrder::query()->whereNotNull('submitted_at')
            ->when($branchId !== null, fn (Builder $query) => $query->where('branch_id', $branchId));
    }

    /** @return Builder<PrintOrder> */
    public function in(OrderList $list): Builder
    {
        return $list->apply($this->query());
    }

    /** @return array<string, int> how much work waits in each list */
    public function openCounts(): array
    {
        return [
            OrderList::New->value => $this->in(OrderList::New)->count(),
            OrderList::Pending->value => $this->in(OrderList::Pending)->count(),
            OrderList::Printing->value => $this->in(OrderList::Printing)->count(),
        ];
    }

    /**
     * Days and months follow the shop's own clock.
     *
     * @return array<string, int>
     */
    public function today(Shop $shop): array
    {
        $day = now($shop->timezone)->startOfDay()->utc();

        return [
            'received' => $this->query()->where('submitted_at', '>=', $day)->count(),
            'completed' => $this->in(OrderList::Completed)->where('completed_at', '>=', $day)->count(),
            'cancelled' => $this->in(OrderList::Cancelled)->where('submitted_at', '>=', $day)->count(),
        ];
    }

    /** @return array{today: int, month: int} the value of printed orders */
    public function revenue(Shop $shop): array
    {
        $now = now($shop->timezone);
        $since = fn ($start): int => (int) $this->query()->where('status', PrintOrderStatus::Completed)
            ->where('completed_at', '>=', $start->utc())->sum('total_minor');

        return ['today' => $since($now->startOfDay()), 'month' => $since($now->startOfMonth())];
    }
}
