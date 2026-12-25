<?php

namespace Tests\Feature\Access;

use App\Models\AuditLog;
use App\Models\Plan;
use App\Models\PlatformSetting;
use App\Models\PrintOrder;
use App\Models\Shop;
use App\Models\Subscription;
use App\Models\User;
use App\Support\AuditLogger;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

class PlatformAdminTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = User::factory()->masterAdmin()->create();
    }

    private function order(string $status, array $values, ?Shop $shop = null): void
    {
        $this->platformWide(fn () => PrintOrder::factory()->for($shop ?? Shop::factory())->create(['status' => $status, 'print_session_id' => null, ...$values]));
    }

    /** @return array<string, mixed> */
    private function settings(array $changes = []): array
    {
        return [
            'support_email' => 'help@example.com', 'support_phone' => null, 'timezone' => 'Asia/Kolkata', 'currency' => 'INR',
            'orders_paused' => false, 'subscription_required' => false, 'trial_days' => 14, 'grace_days' => 7, ...$changes,
        ];
    }

    #[TestWith(['get', '/admin'])]
    #[TestWith(['get', '/admin/subscriptions'])]
    #[TestWith(['post', '/admin/plans'])]
    #[TestWith(['get', '/admin/audit-log'])]
    #[TestWith(['get', '/admin/settings'])]
    #[TestWith(['put', '/admin/settings'])]
    public function test_only_the_master_admin_gets_in(string $method, string $address): void
    {
        $this->{$method}($address)->assertRedirect('/login');
        $this->actingAs(Shop::factory()->create()->owner)->{$method}($address)->assertForbidden();
    }

    public function test_the_overview_counts_by_the_platforms_own_calendar(): void
    {
        // 00:30 on 1 March in Kolkata, still February in UTC.
        $this->travelTo('2026-02-28 19:00:00');
        $busy = Shop::factory()->create(['name' => 'Busy', 'status' => 'active']);
        Shop::factory()->create(['status' => 'suspended']);
        $this->order('completed', ['submitted_at' => now(), 'completed_at' => now(), 'total_minor' => 500], $busy);
        $this->order('completed', ['submitted_at' => now()->subHour(), 'completed_at' => now()->subHour(), 'total_minor' => 700], $busy);
        $this->order('completed', ['submitted_at' => now()->subYears(2), 'completed_at' => now()->subYears(2), 'total_minor' => 9000], $busy);
        $this->order('completed', ['submitted_at' => now(), 'completed_at' => now(), 'total_minor' => 100, 'currency' => 'USD'], $busy);
        $this->order('cancelled', ['submitted_at' => now(), 'total_minor' => 800], $busy);
        $this->order('uploaded', ['submitted_at' => null], $busy);

        $this->actingAs($this->admin)->get('/admin')->assertInertia(fn ($page) => $page
            ->has('ordersPerDay', 30)
            ->where('ordersPerDay.29', ['date' => '2026-03-01', 'value' => 3])
            ->where('ordersPerDay.28', ['date' => '2026-02-28', 'value' => 1])
            ->has('printedValue', 12)
            ->where('printedValue.11', ['date' => '2026-03-01', 'value' => 500])
            ->where('printedValue.10', ['date' => '2026-02-01', 'value' => 700])
            ->where('totalOrders', 5)
            ->where('shops.total', 2)->where('shops.suspended', 1)
            ->has('busiest', 1)->where('busiest.0.orders', 3));
    }

    public function test_recurring_revenue_counts_paying_shops_only(): void
    {
        $this->platformWide(function (): void {
            $yearly = Plan::factory()->create(['billing_interval' => 'yearly']);
            $monthly = Plan::factory()->create(['billing_interval' => 'monthly']);
            Subscription::factory()->for($monthly)->create(['price_minor' => 50000]);
            Subscription::factory()->for($yearly)->create(['price_minor' => 120000]);
            Subscription::factory()->for($monthly)->create(['price_minor' => 70000, 'status' => 'trialing']);
            Subscription::factory()->for($monthly)->create(['price_minor' => 70000, 'status' => 'cancelled']);
        });

        $this->actingAs($this->admin)->get('/admin/subscriptions')->assertInertia(fn ($page) => $page->where('recurringRevenue', 60000));
    }

    public function test_settings_are_validated_saved_and_recorded(): void
    {
        $this->actingAs($this->admin)->put('/admin/settings', $this->settings(['timezone' => 'Mars/Base', 'currency' => 'JPY', 'trial_days' => 400, 'support_email' => 'x']))
            ->assertSessionHasErrors(['timezone', 'currency', 'trial_days', 'support_email']);

        $this->put('/admin/settings', $this->settings(['grace_days' => 3]))->assertSessionHasNoErrors();
        $this->assertSame([3, 'help@example.com'], [PlatformSetting::current()->grace_days, PlatformSetting::current()->support_email]);
        $log = $this->platformWide(fn () => AuditLog::query()->where('action', 'platform.settings_changed')->sole());
        $this->assertEquals(['support_email' => 'help@example.com', 'grace_days' => 3], $log->details['to']);
    }

    public function test_support_details_reach_shops_and_new_shops_get_the_platforms_currency(): void
    {
        Notification::fake();
        $this->actingAs($this->admin)->put('/admin/settings', $this->settings(['currency' => 'USD']));
        $this->post('/admin/shops', ['name' => 'New', 'timezone' => 'Asia/Kolkata', 'owner_name' => 'A', 'owner_email' => 'a@example.com'])->assertSessionHasNoErrors();
        $shop = Shop::query()->where('name', 'New')->sole();
        $this->assertSame('USD', $shop->currency);

        $shop->forceFill(['status' => 'suspended'])->save();
        $this->flushSession();
        $this->actingAs($shop->owner)->get("/shops/{$shop->public_id}")->assertForbidden()
            ->assertInertia(fn ($page) => $page->where('support.email', 'help@example.com'));
    }

    public function test_the_audit_log_can_be_searched(): void
    {
        $shop = Shop::factory()->create(['name' => 'Corner Prints']);
        $audit = app(AuditLogger::class);
        $this->platformWide(function () use ($audit, $shop): void {
            $this->travelTo('2026-03-01 10:00:00');
            $audit->record('shop.activated', $this->admin, $shop, $shop);
            $this->travelTo('2026-03-05 20:00:00');
            $audit->record('order.printed', $shop->owner, $shop);
            $audit->record('admin.created', subject: $this->admin);
        });
        $this->actingAs($this->admin);
        $actions = fn (string $query) => array_column($this->get("/admin/audit-log?{$query}")->assertOk()->inertiaPage()['props']['logs'], 'action');

        $this->assertSame(['admin.created', 'order.printed', 'shop.activated'], $actions(''));
        $this->assertSame(['order.printed', 'shop.activated'], $actions('search=corner'));
        $this->assertSame(['order.printed'], $actions('search='.urlencode($shop->owner->email)));
        $this->assertSame(['shop.activated'], $actions('area=shop'));
        // 20:00 UTC on the 5th is already the 6th in Kolkata.
        $this->assertSame([], $actions('from=2026-03-02&to=2026-03-05'));
        $this->assertCount(2, $actions('from=2026-03-06'));
        $this->assertSame([], $actions('search=%25'));
        $this->get('/admin/audit-log?area=everything')->assertSessionHasErrors('area');
    }
}
