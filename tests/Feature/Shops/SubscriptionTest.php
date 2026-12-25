<?php

namespace Tests\Feature\Shops;

use App\Enums\EmployeePermission;
use App\Enums\SubscriptionStatus;
use App\Models\Plan;
use App\Models\PlatformSetting;
use App\Models\PrintOrder;
use App\Models\ShopBranch;
use App\Models\ShopEmployee;
use App\Models\Subscription;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\Concerns\PrintsDocuments;
use Tests\TestCase;

class SubscriptionTest extends TestCase
{
    use PrintsDocuments, RefreshDatabase;

    private User $admin;

    private string $action;

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
        $this->travelTo('2026-03-31 10:00:00');
        $this->openShop();
        $this->admin = User::factory()->masterAdmin()->create();
        $this->action = "/admin/shops/{$this->shop->public_id}/subscription";
    }

    private function plan(array $values = []): Plan
    {
        return Plan::factory()->create(['billing_interval' => 'monthly', 'price_minor' => 49900, 'max_branches' => null, 'max_employees' => null, 'max_orders_per_month' => null, ...$values]);
    }

    private function subscribe(Plan $plan, array $values = []): Subscription
    {
        return $this->platformWide(fn () => Subscription::factory()->for($this->shop)->for($plan)->create($values));
    }

    private function subscription(): Subscription
    {
        return $this->platformWide(fn () => Subscription::query()->latest('id')->firstOrFail());
    }

    /** @return array<string, mixed> */
    private function form(array $changes = []): array
    {
        return [
            'name' => 'Basic', 'description' => null, 'billing_interval' => 'monthly', 'price' => '499.50',
            'max_branches' => 1, 'max_employees' => 2, 'max_orders_per_month' => null, 'is_active' => true, ...$changes,
        ];
    }

    public function test_the_master_admin_manages_plans(): void
    {
        $this->actingAs($this->admin)->post('/admin/plans', $this->form(['price' => '-1', 'max_branches' => 0]))->assertSessionHasErrors(['price', 'max_branches']);
        $this->post('/admin/plans', $this->form())->assertSessionHasNoErrors();
        $plan = Plan::query()->sole();
        $this->assertSame([49950, 'INR', null], [$plan->price_minor, $plan->currency, $plan->max_orders_per_month]);

        $this->post('/admin/plans', $this->form())->assertSessionHasErrors('name');
        $this->put("/admin/plans/{$plan->public_id}", $this->form(['billing_interval' => 'yearly']))->assertSessionHasErrors('billing_interval');

        // A new price does not touch what a shop agreed to.
        $this->subscribe($plan, ['price_minor' => 49950]);
        $this->put("/admin/plans/{$plan->public_id}", $this->form(['price' => '900']))->assertSessionHasNoErrors();
        $this->assertSame([90000, 49950], [Plan::query()->sole()->price_minor, $this->subscription()->price_minor]);
        $this->get('/admin/subscriptions')->assertInertia(fn ($page) => $page->where('plans.0.shops', 1)->where('shops.data.0.subscription.price', 49950));
        $this->get('/admin/subscriptions?status=none')->assertInertia(fn ($page) => $page->has('shops.data', 0));
    }

    public function test_a_subscription_is_started_changed_renewed_and_cancelled(): void
    {
        [$basic, $pro, $retired] = [$this->plan(), $this->plan(['price_minor' => 99900]), $this->plan(['is_active' => false])];
        $this->actingAs($this->admin);

        $this->post($this->action, ['plan' => $retired->public_id, 'trial_days' => 0])->assertSessionHasErrors('plan');
        $this->post($this->action, ['plan' => $basic->public_id, 'trial_days' => 0])->assertSessionHasNoErrors();
        // One month after 31 March is 30 April, not 1 May.
        $this->assertSame('2026-04-30', $this->subscription()->current_period_ends_at->toDateString());
        $this->post($this->action, ['plan' => $basic->public_id, 'trial_days' => 0])->assertSessionHasErrors('plan');

        $this->put($this->action, ['plan' => $pro->public_id])->assertSessionHasNoErrors();
        $this->assertSame([$pro->id, 99900, '2026-04-30'], [$this->subscription()->plan_id, $this->subscription()->price_minor, $this->subscription()->current_period_ends_at->toDateString()]);

        $this->post("{$this->action}/renew")->assertSessionHasNoErrors();
        $this->assertSame('2026-05-30', $this->subscription()->current_period_ends_at->toDateString());

        $this->delete($this->action)->assertSessionHasNoErrors();
        $this->assertSame(SubscriptionStatus::Cancelled, $this->subscription()->status);
        $this->post("{$this->action}/renew")->assertSessionHasErrors('plan');

        $this->post($this->action, ['plan' => $basic->public_id, 'trial_days' => 14])->assertSessionHasNoErrors();
        $this->assertSame([SubscriptionStatus::Trialing, '2026-04-14'], [$this->subscription()->status, $this->subscription()->current_period_ends_at->toDateString()]);
        $this->assertDatabaseHas('audit_logs', ['action' => 'subscription.cancelled', 'shop_id' => $this->shop->id]);
    }

    public function test_a_shop_cannot_change_its_own_subscription(): void
    {
        $plan = $this->plan();
        $this->actingAs($this->shop->owner);

        $this->post($this->action, ['plan' => $plan->public_id, 'trial_days' => 90])->assertForbidden();
        $this->post("{$this->action}/renew")->assertForbidden();
        $this->subscribe($plan);
        $this->get("/shops/{$this->shop->public_id}/profile")->assertInertia(fn ($page) => $page->where('subscription.plan', $plan->name)->has('usage', 3));
    }

    public function test_an_ended_subscription_becomes_past_due_and_then_expires(): void
    {
        $this->subscribe($this->plan(), ['current_period_ends_at' => now()->addDay()]);

        $this->travel(2)->days();
        $this->artisan('proxex:update-subscriptions');
        $this->assertSame(SubscriptionStatus::PastDue, $this->subscription()->status);

        $this->travel(7)->days();
        $this->artisan('proxex:update-subscriptions');
        $this->assertSame(SubscriptionStatus::Expired, $this->subscription()->status);
    }

    public function test_a_required_subscription_stops_new_orders_but_not_the_customers_control(): void
    {
        $url = $this->scan();
        $this->upload($url);
        $file = $this->latestFile();
        PlatformSetting::current()->forceFill(['subscription_required' => true])->save();

        $this->post("{$url}/order", ['total' => 200])->assertSessionHasErrors();
        $this->get($url)->assertOk()->assertInertia(fn ($page) => $page->where('isOpen', false));
        $this->delete("{$url}/files/{$file->public_id}")->assertSessionHas('notice', 'File deleted.');

        // The dates count, even when the scheduler has not marked the subscription yet.
        $subscription = $this->subscribe($this->plan(), ['current_period_ends_at' => now()->subDays(8)]);
        $this->get($url)->assertInertia(fn ($page) => $page->where('isOpen', false));
        $this->platformWide(fn () => $subscription->forceFill(['current_period_ends_at' => now()->subDays(6)])->save());
        $this->get($url)->assertInertia(fn ($page) => $page->where('isOpen', true));
    }

    public function test_the_monthly_order_limit_follows_the_shops_calendar(): void
    {
        $this->subscribe($this->plan(['max_orders_per_month' => 1]), ['current_period_ends_at' => now()->addYear()]);
        $this->platformWide(fn () => PrintOrder::factory()->for($this->shop)->create(['status' => 'completed', 'submitted_at' => now(), 'print_session_id' => null]));

        $this->get("/p/{$this->code->token}")->assertInertia(fn ($page) => $page->component('Customer/Closed'));
        $this->actingAs($this->shop->owner)->get("/shops/{$this->shop->public_id}")
            ->assertInertia(fn ($page) => $page->where('closedBecause', 'The shop has reached its plan’s monthly order limit (1).'));

        // 1 April in Kolkata begins at 18:30 UTC.
        $this->travelTo('2026-03-31 18:31:00');
        $this->scan();
    }

    public function test_pausing_the_platform_stops_every_shop(): void
    {
        PlatformSetting::current()->forceFill(['orders_paused' => true])->save();

        $this->get("/p/{$this->code->token}")->assertInertia(fn ($page) => $page->component('Customer/Closed'));
    }

    public function test_branch_and_employee_limits_stop_additions_only(): void
    {
        [$closed, $former] = $this->platformWide(function (): array {
            ShopBranch::factory()->for($this->shop)->create(['is_active' => true]);
            ShopEmployee::factory()->for($this->shop)->create();

            return [ShopBranch::factory()->for($this->shop)->create(['is_active' => false, 'is_primary' => false]), ShopEmployee::factory()->for($this->shop)->create(['is_active' => false])];
        });
        $this->subscribe($this->plan(['max_branches' => 1, 'max_employees' => 1]));
        $branches = "/admin/shops/{$this->shop->public_id}/branches";
        $this->actingAs($this->admin);
        $this->post($branches, ['name' => 'North', 'code' => 'NORTH'])->assertSessionHasErrors('name');
        $this->put("{$branches}/{$closed->public_id}/active", ['active' => true])->assertSessionHasErrors('plan');

        $this->flushSession();
        $this->actingAs($this->shop->owner);
        $employees = "/shops/{$this->shop->public_id}/employees";
        $person = ['name' => 'Ravi', 'email' => 'ravi@example.com', 'permissions' => [EmployeePermission::UpdateOrderStatus->value]];
        $this->post($employees, $person)->assertSessionHasErrors('name');
        $this->assertDatabaseMissing('users', ['email' => 'ravi@example.com']);
        $this->put("{$employees}/{$former->public_id}/active", ['active' => true])->assertSessionHasErrors('plan');

        Plan::query()->update(['max_employees' => 2]);
        $this->post($employees, $person)->assertSessionHasNoErrors();
    }
}
