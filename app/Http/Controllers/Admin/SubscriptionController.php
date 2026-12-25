<?php

namespace App\Http\Controllers\Admin;

use App\Billing\ManageSubscription;
use App\Enums\BillingInterval;
use App\Enums\SubscriptionStatus;
use App\Models\Plan;
use App\Models\PlatformSetting;
use App\Models\Shop;
use App\Models\Subscription;
use App\Models\User;
use App\Platform\PlatformStats;
use App\Support\AuditLogger;
use App\Support\Money;
use App\Support\SubscriptionData;
use App\Tenancy\ShopContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/** The plans on offer, and the subscription of each shop. */
class SubscriptionController
{
    public function index(Request $request, ShopContext $context): Response
    {
        $live = [SubscriptionStatus::Trialing, SubscriptionStatus::Active, SubscriptionStatus::PastDue];
        $status = $request->validate(['status' => ['nullable', Rule::in(['none', ...array_column($live, 'value')])]])['status'] ?? null;

        return Inertia::render('Admin/Subscriptions', [
            'status' => $status,
            'currency' => PlatformSetting::current()->currency,
            ...$context->runPlatformWide(fn (): array => [
                'recurringRevenue' => (new PlatformStats(PlatformSetting::current()))->recurringRevenue(),
                'plans' => Plan::query()->withCount(['subscriptions' => fn ($query) => $query->whereIn('status', $live)])
                    ->orderByDesc('is_active')->orderBy('price_minor')->get()
                    ->map(fn (Plan $plan) => [
                        ...SubscriptionData::plan($plan),
                        'priceText' => Money::toDecimal($plan->price_minor),
                        'description' => $plan->description,
                        'isActive' => $plan->is_active,
                        'shops' => (int) $plan->getAttribute('subscriptions_count'),
                    ]),
                'shops' => Shop::query()->with('subscription.plan')
                    ->when($status === 'none', fn ($query) => $query->whereDoesntHave('subscription'))
                    ->when($status !== null && $status !== 'none', fn ($query) => $query->whereHas('subscription', fn ($query) => $query->where('status', $status)))
                    ->orderBy('name')->orderBy('id')->paginate(20)->withQueryString()
                    ->through(fn (Shop $shop) => [
                        'id' => $shop->public_id,
                        'name' => $shop->name,
                        'subscription' => SubscriptionData::subscription($shop->subscription),
                    ]),
            ]),
        ]);
    }

    public function storePlan(Request $request, AuditLogger $audit): RedirectResponse
    {
        $this->savePlan($request, new Plan, $audit, 'plan.created');

        return back()->with('notice', 'Plan added.');
    }

    /** Shops keep the price they agreed to until their plan is changed. Limits apply to everyone on the plan at once. */
    public function updatePlan(Request $request, Plan $plan, AuditLogger $audit): RedirectResponse
    {
        $this->savePlan($request, $plan, $audit, 'plan.updated');

        return back()->with('notice', 'Plan saved.');
    }

    public function start(Request $request, Shop $shop, ManageSubscription $subscriptions): RedirectResponse
    {
        $days = $request->validate(['trial_days' => ['required', 'integer', 'between:0,90']])['trial_days'];
        $subscriptions->start($this->admin($request), $shop, $this->chosenPlan($request), (int) $days);

        return back()->with('notice', 'Subscription started.');
    }

    public function changePlan(Request $request, Shop $shop, ManageSubscription $subscriptions): RedirectResponse
    {
        $subscriptions->changePlan($this->admin($request), $shop, $this->chosenPlan($request));

        return back()->with('notice', 'Plan changed.');
    }

    public function renew(Request $request, Shop $shop, ManageSubscription $subscriptions): RedirectResponse
    {
        $subscriptions->renew($this->admin($request), $shop);

        return back()->with('notice', 'Subscription renewed.');
    }

    public function cancel(Request $request, Shop $shop, ManageSubscription $subscriptions): RedirectResponse
    {
        $subscriptions->cancel($this->admin($request), $shop);

        return back()->with('notice', 'Subscription cancelled.');
    }

    private function savePlan(Request $request, Plan $plan, AuditLogger $audit, string $action): void
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:60', Rule::unique('plans', 'name')->ignore($plan->id)],
            'description' => ['nullable', 'string', 'max:255'],
            'billing_interval' => ['required', Rule::enum(BillingInterval::class)],
            'price' => ['required', 'string', 'regex:'.Money::PATTERN],
            'max_branches' => ['nullable', 'integer', 'between:1,1000'],
            'max_employees' => ['nullable', 'integer', 'between:0,1000'],
            'max_orders_per_month' => ['nullable', 'integer', 'between:1,1000000'],
            'is_active' => ['required', 'boolean'],
        ], ['price.regex' => 'Enter a price such as 499 or 499.50.']);

        // Changing it would give running subscriptions a different length for the same price.
        if ($plan->exists && $plan->billing_interval->value !== $data['billing_interval']) {
            throw ValidationException::withMessages(['billing_interval' => 'Add a new plan to bill at another interval.']);
        }

        DB::transaction(function () use ($request, $plan, $data, $audit, $action): void {
            $plan->fill([
                ...collect($data)->except('price')->all(),
                'price_minor' => Money::toMinor($data['price']),
            ]);

            if (! $plan->exists) {
                $plan->fill(['code' => Str::limit(Str::slug($data['name']) ?: 'plan', 30, '').'-'.Str::lower(Str::random(6)), 'currency' => PlatformSetting::current()->currency]);
            }

            $plan->save();
            $audit->record($action, $request->user(), subject: $plan, details: ['plan' => $plan->name]);
        });
    }

    private function chosenPlan(Request $request): Plan
    {
        $id = $request->validate(['plan' => ['required', 'string']])['plan'];

        return Plan::query()->where('public_id', $id)->where('is_active', true)->first()
            ?? throw ValidationException::withMessages(['plan' => 'Choose a plan from the list.']);
    }

    private function admin(Request $request): User
    {
        /** @var User */
        return $request->user();
    }
}
