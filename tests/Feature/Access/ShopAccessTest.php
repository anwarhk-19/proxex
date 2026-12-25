<?php

namespace Tests\Feature\Access;

use App\Enums\EmployeePermission;
use App\Enums\PrintOrderStatus;
use App\Models\PrintFile;
use App\Models\PrintOrder;
use App\Models\Shop;
use App\Models\ShopBranch;
use App\Models\ShopEmployee;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class ShopAccessTest extends TestCase
{
    use RefreshDatabase;

    private Shop $shop;

    private Shop $otherShop;

    private User $admin;

    private ShopEmployee $employee;

    protected function setUp(): void
    {
        parent::setUp();

        $this->shop = Shop::factory()->create();
        $this->otherShop = Shop::factory()->create();
        $this->admin = User::factory()->masterAdmin()->create();
        $this->employee = $this->platformWide(fn () => ShopEmployee::factory()->for($this->shop)->create());
    }

    /** @param array<string, mixed> $state */
    private function file(array $state = [], ?PrintOrder $order = null): PrintFile
    {
        return $this->platformWide(function () use ($state, $order) {
            $order ??= PrintOrder::factory()->for($this->shop)->create();

            return PrintFile::factory()->for($this->shop)->create(['print_order_id' => $order->id, ...$state]);
        });
    }

    public function test_every_staff_page_requires_signing_in(): void
    {
        $checked = 0;

        foreach (Route::getRoutes() as $route) {
            if (preg_match('#^(admin|shops|dashboard|account|logout)#', $route->uri())) {
                $url = '/'.preg_replace('/\{\w+\}/', $this->shop->public_id, str_replace('{format}', 'png', $route->uri()));
                $this->call($route->methods()[0], $url)->assertRedirect('/login');
                $checked++;
            }
        }

        $this->assertGreaterThanOrEqual(10, $checked);
    }

    /** Starts a fresh session. Swapping users inside one session is refused by AuthenticateSession. */
    private function signInAs(User $user): static
    {
        $this->flushSession();

        return $this->actingAs($user);
    }

    public function test_only_the_master_admin_opens_the_admin_area(): void
    {
        $this->signInAs($this->admin)->get('/admin')->assertOk();
        $this->signInAs($this->shop->owner)->get('/admin')->assertForbidden();
        $this->signInAs($this->employee->user)->get('/admin')->assertForbidden();
    }

    public function test_only_members_open_a_shop_and_others_cannot_tell_it_exists(): void
    {
        $url = "/shops/{$this->shop->public_id}";

        $this->signInAs($this->shop->owner)->get($url)->assertOk();
        $this->signInAs($this->employee->user)->get($url)->assertOk();
        $this->signInAs($this->otherShop->owner)->get($url)->assertNotFound();
        $this->signInAs($this->admin)->get($url)->assertNotFound();
        $this->signInAs($this->shop->owner)->get('/shops/01ARZ3NDEKTSV4RRFFQ69G5FAV')->assertNotFound();
    }

    public function test_removing_an_employee_ends_access_on_the_next_request(): void
    {
        $url = "/shops/{$this->shop->public_id}";
        $this->actingAs($this->employee->user)->get($url)->assertOk();

        $this->platformWide(fn () => $this->employee->forceFill(['is_active' => false])->save());

        $this->get($url)->assertNotFound();
        $this->get('/dashboard')->assertOk()->assertInertia(fn ($page) => $page->component('ChooseShop')->has('shops', 0));
    }

    public function test_a_suspended_shop_is_closed_to_its_members(): void
    {
        $file = $this->file();
        $this->assertTrue($this->shop->owner->can('preview', $file));

        $this->shop->forceFill(['status' => 'suspended'])->save();

        $this->actingAs($this->shop->owner)->get("/shops/{$this->shop->public_id}")
            ->assertForbidden()->assertInertia(fn ($page) => $page->component('Shop/Suspended'));
        $this->assertFalse($this->shop->owner->can('preview', $file));
        $this->assertFalse($this->shop->owner->can('pricing.manage', $this->shop));
    }

    public function test_permissions_apply_only_where_they_were_granted(): void
    {
        $this->platformWide(fn () => $this->employee->forceFill(['permissions' => [EmployeePermission::ManagePricing]])->save());
        $user = $this->employee->user;

        $this->assertTrue($user->can('pricing.manage', $this->shop));
        $this->assertFalse($user->can('reports.view', $this->shop));
        $this->assertFalse($user->can('pricing.manage', $this->otherShop));

        foreach (EmployeePermission::cases() as $permission) {
            $this->assertTrue($this->shop->owner->can($permission->value, $this->shop));
            $this->assertFalse($this->shop->owner->can($permission->value, $this->otherShop));
        }
    }

    public function test_members_preview_and_print_but_nobody_downloads_deletes_or_extends(): void
    {
        $file = $this->file();

        foreach ([$this->shop->owner, $this->employee->user] as $member) {
            $this->assertTrue($member->can('preview', $file));
            $this->assertTrue($member->can('print', $file));
        }

        foreach ([$this->shop->owner, $this->employee->user, $this->otherShop->owner, $this->admin] as $user) {
            $this->assertFalse($user->can('download', $file));
            $this->assertFalse($user->can('delete', $file));
            $this->assertFalse($user->can('extendRetention', $file));
        }
    }

    public function test_other_shops_and_the_admin_cannot_preview(): void
    {
        $file = $this->file();

        $this->assertFalse($this->otherShop->owner->can('preview', $file));
        $this->assertFalse($this->admin->can('preview', $file));
    }

    public function test_expired_revoked_and_unsubmitted_files_cannot_be_previewed(): void
    {
        $draft = $this->platformWide(fn () => PrintOrder::factory()->for($this->shop)
            ->create(['status' => PrintOrderStatus::Uploaded, 'submitted_at' => null]));

        $this->assertFalse($this->shop->owner->can('preview', $this->file(['expires_at' => now()->subSecond()])));
        $this->assertFalse($this->shop->owner->can('preview', $this->file(['access_revoked_at' => now()])));
        $this->assertFalse($this->shop->owner->can('preview', $this->file(order: $draft)));
        $this->assertFalse($this->shop->owner->can('preview', $this->file(['print_order_id' => null])));
    }

    public function test_an_employee_tied_to_a_branch_only_sees_its_orders(): void
    {
        [$mine, $other, $unassigned] = $this->platformWide(function () {
            [$a, $b] = ShopBranch::factory()->for($this->shop)->count(2)->create();
            $this->employee->forceFill(['branch_id' => $a->id])->save();

            return array_map(fn (?int $id) => PrintOrder::factory()->for($this->shop)->create(['branch_id' => $id]), [$a->id, $b->id, null]);
        });
        $user = $this->employee->user;

        $this->assertTrue($user->can('view', $mine));
        $this->assertFalse($user->can('view', $other));
        $this->assertFalse($user->can('view', $unassigned));
        $this->assertFalse($user->can('preview', $this->file(order: $other)));
        $this->assertTrue($this->shop->owner->can('view', $other));
    }

    public function test_updating_order_status_needs_its_permission(): void
    {
        $order = $this->platformWide(fn () => PrintOrder::factory()->for($this->shop)->create());
        $this->assertFalse($this->employee->user->can('updateStatus', $order));
        $this->assertTrue($this->employee->user->can('print', $order));

        $this->platformWide(fn () => $this->employee->forceFill(['permissions' => [EmployeePermission::UpdateOrderStatus]])->save());
        $this->assertTrue($this->employee->user->can('updateStatus', $order));
    }
}
