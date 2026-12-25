<?php

namespace App\Platform;

use App\Enums\BillingInterval;
use App\Enums\PrintOrderStatus;
use App\Enums\ShopStatus;
use App\Models\PlatformSetting;
use App\Models\PrintOrder;
use App\Models\Shop;
use App\Models\Subscription;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Numbers across every shop. Counts and totals only, never a customer or a file.
 * Days and months follow the platform's time zone. Run platform wide.
 */
final class PlatformStats
{
    public function __construct(private readonly PlatformSetting $settings) {}

    /** @return array{total: int, active: int, pending: int, suspended: int} */
    public function shops(): array
    {
        $counts = Shop::query()->toBase()->selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status');

        return [
            'total' => (int) $counts->sum(),
            'active' => (int) ($counts[ShopStatus::Active->value] ?? 0),
            'pending' => (int) ($counts[ShopStatus::Pending->value] ?? 0),
            'suspended' => (int) ($counts[ShopStatus::Suspended->value] ?? 0),
        ];
    }

    public function totalOrders(): int
    {
        return PrintOrder::query()->whereNotNull('submitted_at')->count();
    }

    /** @return list<array{date: string, value: int}> orders sent on each of the last 30 days */
    public function ordersPerDay(): array
    {
        $first = now($this->settings->timezone)->startOfDay()->subDays(29);

        return $this->perPeriod('submitted_at', 'count(case when %s then 1 end)', array_map(fn (int $day) => $first->addDays($day), range(0, 30)),
            fn (Builder $query) => $query);
    }

    /** @return list<array{date: string, value: int}> the value of printed orders in each of the last 12 months */
    public function printedValuePerMonth(): array
    {
        $first = now($this->settings->timezone)->startOfMonth()->subMonths(11);

        return $this->perPeriod('completed_at', 'coalesce(sum(case when %s then total_minor end), 0)', array_map(fn (int $month) => $first->addMonths($month), range(0, 12)),
            fn (Builder $query) => $query->where('status', PrintOrderStatus::Completed->value)->where('currency', $this->settings->currency));
    }

    public function adViewsThisMonth(): int
    {
        return (int) DB::table('ad_daily_stats')->where('date', '>=', now($this->settings->timezone)->startOfMonth()->toDateString())->sum('views');
    }

    /** What all paying shops together are worth per month. A yearly plan counts for a twelfth. */
    public function recurringRevenue(): int
    {
        return (int) Subscription::query()->paying()->join('plans', 'plans.id', '=', 'subscriptions.plan_id')
            ->where('subscriptions.currency', $this->settings->currency)->toBase()
            ->sum(DB::raw("case when plans.billing_interval = '".BillingInterval::Yearly->value."' then round(subscriptions.price_minor / 12) else subscriptions.price_minor end"));
    }

    /** @return list<array{id: string, name: string, orders: int}> this month's busiest shops */
    public function busiestShops(): array
    {
        $since = now($this->settings->timezone)->startOfMonth()->utc();

        return array_values(Shop::query()->withCount(['orders' => fn ($query) => $query->where('submitted_at', '>=', $since)])
            ->having('orders_count', '>', 0)->orderByDesc('orders_count')->orderBy('name')->limit(5)->get()
            ->map(fn (Shop $shop) => ['id' => $shop->public_id, 'name' => $shop->name, 'orders' => (int) $shop->getAttribute('orders_count')])->all());
    }

    /**
     * One pass over the index, with boundaries worked out here. MySQL would need its
     * own time zone tables to group by local days, and those are often missing.
     *
     * @param  list<CarbonImmutable>  $edges  one more than there are periods
     * @param  callable(Builder): Builder  $limit
     * @return list<array{date: string, value: int}>
     */
    private function perPeriod(string $column, string $measure, array $edges, callable $limit): array
    {
        $query = $limit(PrintOrder::query()->toBase())
            ->where($column, '>=', $edges[0]->utc())->where($column, '<', $edges[count($edges) - 1]->utc());

        for ($i = 0; $i < count($edges) - 1; $i++) {
            $query->selectRaw(sprintf($measure, "{$column} >= ? and {$column} < ?")." as p{$i}", [$edges[$i]->utc(), $edges[$i + 1]->utc()]);
        }

        $row = (array) $query->first();

        return array_map(fn (int $i) => ['date' => $edges[$i]->toDateString(), 'value' => (int) ($row["p{$i}"] ?? 0)], range(0, count($edges) - 2));
    }
}
