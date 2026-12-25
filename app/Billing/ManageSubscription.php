<?php

namespace App\Billing;

use App\Enums\BillingInterval;
use App\Enums\SubscriptionStatus;
use App\Models\Plan;
use App\Models\Shop;
use App\Models\Subscription;
use App\Models\User;
use App\Support\AuditLogger;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Every change to a shop's subscription. Requires the shop's context. */
class ManageSubscription
{
    public function __construct(private readonly AuditLogger $audit) {}

    public function start(User $admin, Shop $shop, Plan $plan, int $trialDays): void
    {
        DB::transaction(function () use ($admin, $shop, $plan, $trialDays): void {
            Shop::query()->lockForUpdate()->findOrFail($shop->id);

            if (Subscription::query()->live()->exists()) {
                throw ValidationException::withMessages(['plan' => 'This shop already has a subscription.']);
            }

            $trialEnds = $trialDays > 0 ? now()->addDays($trialDays) : null;
            $subscription = new Subscription;
            $subscription->forceFill([
                'shop_id' => $shop->id,
                'plan_id' => $plan->id,
                'status' => $trialEnds === null ? SubscriptionStatus::Active : SubscriptionStatus::Trialing,
                'price_minor' => $plan->price_minor,
                'currency' => $plan->currency,
                'starts_at' => now(),
                'trial_ends_at' => $trialEnds,
                'current_period_ends_at' => $trialEnds ?? $this->onePeriodAfter(now(), $plan),
            ])->save();
            $this->audit->record('subscription.started', $admin, $shop, $subscription, ['plan' => $plan->name, 'trial_days' => $trialDays]);
        });
    }

    /** The paid period stays. The new price counts from the next renewal, and the new limits at once. */
    public function changePlan(User $admin, Shop $shop, Plan $plan): void
    {
        $this->change($shop, function (Subscription $subscription) use ($admin, $shop, $plan): void {
            $from = $subscription->plan->name;
            $subscription->forceFill(['plan_id' => $plan->id, 'price_minor' => $plan->price_minor, 'currency' => $plan->currency])->save();
            $this->audit->record('subscription.plan_changed', $admin, $shop, $subscription, ['from' => $from, 'to' => $plan->name]);
        });
    }

    /** Adds one period. A late renewal counts from the old end date, because the shop went on using it. */
    public function renew(User $admin, Shop $shop): void
    {
        $this->change($shop, function (Subscription $subscription) use ($admin, $shop): void {
            $endsAt = $this->onePeriodAfter($subscription->current_period_ends_at, $subscription->plan);
            $subscription->forceFill([
                'status' => SubscriptionStatus::Active,
                'current_period_ends_at' => $endsAt->isFuture() ? $endsAt : $this->onePeriodAfter(now(), $subscription->plan),
            ])->save();
            $this->audit->record('subscription.renewed', $admin, $shop, $subscription, ['until' => $subscription->current_period_ends_at->toDateString()]);
        });
    }

    public function cancel(User $admin, Shop $shop): void
    {
        $this->change($shop, function (Subscription $subscription) use ($admin, $shop): void {
            $subscription->forceFill(['status' => SubscriptionStatus::Cancelled, 'cancelled_at' => now()])->save();
            $this->audit->record('subscription.cancelled', $admin, $shop, $subscription, ['plan' => $subscription->plan->name]);
        });
    }

    /** @param callable(Subscription): void $change */
    private function change(Shop $shop, callable $change): void
    {
        DB::transaction(function () use ($shop, $change): void {
            Shop::query()->lockForUpdate()->findOrFail($shop->id);
            $subscription = Subscription::query()->live()->with('plan')->first()
                ?? throw ValidationException::withMessages(['plan' => 'This shop has no subscription any more.']);
            $change($subscription);
        });
    }

    private function onePeriodAfter(CarbonImmutable $from, Plan $plan): CarbonImmutable
    {
        return $plan->billing_interval === BillingInterval::Yearly ? $from->addYearNoOverflow() : $from->addMonthNoOverflow();
    }
}
