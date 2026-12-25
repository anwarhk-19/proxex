<?php

namespace App\Console\Commands;

use App\Enums\SubscriptionStatus;
use App\Models\PlatformSetting;
use App\Models\Subscription;
use App\Tenancy\ShopContext;
use Illuminate\Console\Command;

/** Marks subscriptions whose period has ended. PlanLimits looks at the dates, so a late run gives nobody extra time. */
class UpdateSubscriptions extends Command
{
    protected $signature = 'proxex:update-subscriptions';

    protected $description = 'Mark subscriptions that are past due or have expired';

    public function handle(ShopContext $context): int
    {
        $context->runPlatformWide(function (): void {
            Subscription::query()->live()->where('current_period_ends_at', '<=', now()->subDays(PlatformSetting::current()->grace_days))
                ->update(['status' => SubscriptionStatus::Expired]);
            Subscription::query()->whereIn('status', [SubscriptionStatus::Trialing, SubscriptionStatus::Active])
                ->where('current_period_ends_at', '<=', now())->update(['status' => SubscriptionStatus::PastDue]);
        });

        return self::SUCCESS;
    }
}
