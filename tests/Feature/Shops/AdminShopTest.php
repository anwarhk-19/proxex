<?php

namespace Tests\Feature\Shops;

use App\Enums\ShopStatus;
use App\Enums\UserRole;
use App\Models\PrintSetting;
use App\Models\QrCode;
use App\Models\Shop;
use App\Models\ShopBranch;
use App\Models\ShopEmployee;
use App\Models\User;
use App\Notifications\AccountInvitation;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class AdminShopTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        Notification::fake();
        $this->admin = User::factory()->masterAdmin()->create();
        $this->actingAs($this->admin);
    }

    /**
     * @param  array<string, mixed>  $changes
     * @return array<string, mixed>
     */
    private function form(array $changes = []): array
    {
        return [
            'name' => 'Corner Prints', 'timezone' => 'Asia/Kolkata', 'city' => 'Pune',
            'owner_name' => 'Asha', 'owner_email' => 'asha@example.com', ...$changes,
        ];
    }

    public function test_a_new_shop_is_pending_and_has_what_it_needs(): void
    {
        $this->post('/admin/shops', $this->form())->assertSessionHasNoErrors()->assertRedirect();

        $shop = Shop::query()->firstOrFail();
        $this->assertSame(ShopStatus::Pending, $shop->status);
        $this->assertSame(UserRole::ShopOwner, $shop->owner->role);
        $this->platformWide(function () use ($shop) {
            $this->assertTrue(ShopBranch::query()->where('shop_id', $shop->id)->firstOrFail()->is_primary);
            $this->assertSame(1, QrCode::query()->where('shop_id', $shop->id)->count());
            $this->assertSame(1, PrintSetting::query()->where('shop_id', $shop->id)->count());
        });
        Notification::assertSentTo($shop->owner, AccountInvitation::class);
        $this->assertDatabaseHas('audit_logs', ['action' => 'shop.created', 'shop_id' => $shop->id, 'actor_id' => $this->admin->id]);
        $this->get("/admin/shops/{$shop->public_id}")->assertOk();
    }

    public function test_an_owner_can_have_several_shops_and_equal_names_are_fine(): void
    {
        $owner = User::factory()->create(['email' => 'asha@example.com', 'name' => 'Original name']);

        $this->post('/admin/shops', $this->form())->assertSessionHasNoErrors();
        $this->post('/admin/shops', $this->form())->assertSessionHasNoErrors();

        $this->assertSame(2, $owner->ownedShops()->count());
        $this->assertSame('Original name', $owner->fresh()?->name);
        Notification::assertNothingSent();
    }

    public function test_employees_admins_and_suspended_owners_cannot_be_given_a_shop(): void
    {
        $refused = [
            User::factory()->employee()->create(), $this->admin, User::factory()->create(['status' => 'suspended']),
        ];

        foreach ($refused as $user) {
            $this->post('/admin/shops', $this->form(['owner_email' => $user->email]))->assertSessionHasErrors('owner_email');
        }

        $this->assertDatabaseCount('shops', 0);
    }

    public function test_a_failed_creation_leaves_nothing_behind(): void
    {
        ShopBranch::creating(fn () => throw new \RuntimeException('stop'));

        $this->post('/admin/shops', $this->form())->assertStatus(500);

        $this->assertDatabaseCount('shops', 0);
        $this->assertDatabaseMissing('users', ['email' => 'asha@example.com']);
        Notification::assertNothingSent();
    }

    public function test_activating_suspending_and_restoring(): void
    {
        $shop = Shop::factory()->create(['status' => ShopStatus::Pending, 'activated_at' => null]);
        $url = "/admin/shops/{$shop->public_id}";

        $this->post("{$url}/activate")->assertSessionHasNoErrors();
        $this->assertSame(ShopStatus::Active, $shop->refresh()->status);
        $this->post("{$url}/activate")->assertStatus(409);

        $this->post("{$url}/suspend")->assertSessionHasErrors('reason');
        $this->post("{$url}/suspend", ['reason' => 'Unpaid invoice'])->assertSessionHasNoErrors();
        $this->assertSame(ShopStatus::Suspended, $shop->refresh()->status);

        $this->flushSession();
        $this->actingAs($shop->owner)->get("/shops/{$shop->public_id}")->assertForbidden()
            ->assertInertia(fn ($page) => $page->where('reason', 'Unpaid invoice'));

        $this->flushSession();
        $this->actingAs($this->admin)->post("{$url}/activate");
        $this->assertNull($shop->refresh()->suspension_reason);
    }

    public function test_an_employee_is_not_shown_why_the_shop_is_suspended(): void
    {
        $shop = Shop::factory()->suspended()->create(['suspension_reason' => 'Unpaid invoice']);
        $employee = $this->platformWide(fn () => ShopEmployee::factory()->for($shop)->create());

        $this->flushSession();
        $this->actingAs($employee->user)->get("/shops/{$shop->public_id}")->assertForbidden()->assertDontSee('Unpaid invoice');
    }

    public function test_branches_can_be_added_edited_closed_and_made_primary(): void
    {
        $shop = Shop::factory()->create();
        $main = $this->platformWide(fn () => ShopBranch::factory()->for($shop)->create(['is_primary' => true, 'code' => 'MAIN']));
        $url = "/admin/shops/{$shop->public_id}/branches";

        $this->post($url, ['name' => 'North', 'code' => 'MAIN'])->assertSessionHasErrors('code');
        $this->post($url, ['name' => 'North', 'code' => 'NORTH'])->assertSessionHasNoErrors();
        $north = $this->platformWide(fn () => ShopBranch::query()->where('code', 'NORTH')->firstOrFail());

        $this->put("{$url}/{$north->public_id}", ['name' => 'North side', 'code' => 'NORTH'])->assertSessionHasNoErrors();
        $this->put("{$url}/{$main->public_id}/active", ['active' => false])->assertStatus(409);
        $this->put("{$url}/{$north->public_id}/primary")->assertSessionHasNoErrors();
        $this->put("{$url}/{$main->public_id}/active", ['active' => false])->assertSessionHasNoErrors();
        $this->put("{$url}/{$main->public_id}/primary")->assertStatus(409);

        $this->assertDatabaseHas('shop_branches', ['id' => $north->id, 'name' => 'North side', 'is_primary' => true]);
        $this->assertDatabaseHas('shop_branches', ['id' => $main->id, 'is_primary' => false, 'is_active' => false]);
    }

    public function test_a_branch_is_only_reachable_through_its_own_shop(): void
    {
        $shop = Shop::factory()->create();
        $foreign = $this->platformWide(fn () => ShopBranch::factory()->create());

        $this->put("/admin/shops/{$shop->public_id}/branches/{$foreign->public_id}", ['name' => 'X', 'code' => 'X'])->assertNotFound();
    }

    public function test_the_list_can_be_searched_and_filtered(): void
    {
        Shop::factory()->create(['name' => 'Alpha 100%']);
        Shop::factory()->suspended()->create(['name' => 'Beta']);

        $names = fn (string $query): array => array_column($this->get("/admin/shops?{$query}")->assertOk()->inertiaPage()['props']['shops']['data'], 'name');

        $this->assertSame(['Alpha 100%', 'Beta'], $names(''));
        $this->assertSame(['Beta'], $names('status=suspended'));
        $this->assertSame(['Alpha 100%'], $names('search=100%25'));
        $this->assertSame([], $names('search=_lpha'));
        $this->get('/admin/shops?status=nonsense')->assertSessionHasErrors('status');
    }

    public function test_every_admin_route_refuses_owners_and_employees(): void
    {
        $shop = Shop::factory()->create();
        $branch = $this->platformWide(fn () => ShopBranch::factory()->for($shop)->create());
        $employee = $this->platformWide(fn () => ShopEmployee::factory()->for($shop)->create());
        $checked = 0;

        foreach ([$shop->owner, $employee->user] as $user) {
            $this->flushSession();
            $this->actingAs($user);

            foreach (Route::getRoutes() as $route) {
                if (str_starts_with($route->uri(), 'admin')) {
                    $url = str_replace(['{shop}', '{branch}'], [$shop->public_id, $branch->public_id], $route->uri());
                    $this->call($route->methods()[0], "/{$url}")->assertForbidden();
                    $checked++;
                }
            }
        }

        $this->assertGreaterThanOrEqual(26, $checked);
    }

    public function test_an_owner_invitation_is_only_resent_until_accepted(): void
    {
        $shop = Shop::factory()->create();
        $this->post("/admin/shops/{$shop->public_id}/invitation")->assertStatus(409);

        $shop->owner->forceFill(['email_verified_at' => null])->save();
        $this->post("/admin/shops/{$shop->public_id}/invitation")->assertSessionHasNoErrors();
        Notification::assertSentTo($shop->owner, AccountInvitation::class);
    }
}
