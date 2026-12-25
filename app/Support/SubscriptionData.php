<?php

namespace App\Support;

use App\Models\Plan;
use App\Models\Subscription;

class SubscriptionData
{
    /** @return array<string, mixed> */
    public static function plan(Plan $plan): array
    {
        return [
            'id' => $plan->public_id,
            'name' => $plan->name,
            'interval' => $plan->billing_interval->value,
            'price' => $plan->price_minor,
            'currency' => $plan->currency,
            'maxBranches' => $plan->max_branches,
            'maxEmployees' => $plan->max_employees,
            'maxOrders' => $plan->max_orders_per_month,
        ];
    }

    /** @return array<string, mixed>|null */
    public static function subscription(?Subscription $subscription): ?array
    {
        return $subscription === null ? null : [
            'plan' => $subscription->plan->name,
            'planId' => $subscription->plan->public_id,
            'interval' => $subscription->plan->billing_interval->value,
            'status' => $subscription->status->value,
            // What this shop agreed to, which can differ from the plan's price today.
            'price' => $subscription->price_minor,
            'currency' => $subscription->currency,
            'endsAt' => $subscription->current_period_ends_at->toIso8601String(),
        ];
    }
}
