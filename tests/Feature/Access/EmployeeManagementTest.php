<?php

namespace Tests\Feature\Access;

use App\Enums\EmployeePermission;
use App\Models\Shop;
use App\Models\ShopBranch;
use App\Models\ShopEmployee;
use App\Models\User;
use App\Notifications\AccountInvitation;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class EmployeeManagementTest extends TestCase
{
    use RefreshDatabase;

    private Shop $shop;

    private string $url;

    protected function setUp(): void
    {
        parent::setUp();

        Notification::fake();
        $this->shop = Shop::factory()->create();
        $this->url = "/shops/{$this->shop->public_id}/employees";
    }

    private function employee(EmployeePermission ...$permissions): ShopEmployee
    {
        return $this->platformWide(fn () => ShopEmployee::factory()->for($this->shop)->allowedTo(...$permissions)->create());
    }

    /**
     * @param  array<string, mixed>  $changes
     * @return array<string, mixed>
     */
    private function form(array $changes = []): array
    {
        return ['name' => 'Sam', 'email' => 'sam@example.com', 'job_title' => null, 'branch' => null, 'permissions' => [], ...$changes];
    }

    public function test_an_owner_invites_an_employee_who_then_signs_in(): void
    {
        $this->actingAs($this->shop->owner)->post($this->url, $this->form(['permissions' => ['orders.update_status']]))
            ->assertSessionHasNoErrors();

        $user = User::query()->where('email', 'sam@example.com')->firstOrFail();
        $link = '';
        Notification::assertSentTo($user, AccountInvitation::class, function (AccountInvitation $mail) use ($user, &$link): bool {
            $link = $mail->toMail($user)->actionUrl;

            return true;
        });
        $this->post('/logout');

        $props = $this->get($link)->assertOk()->inertiaPage()['props'];
        $this->post('/invitation', [
            'token' => $props['token'], 'email' => $props['email'],
            'password' => 'a brand new secret', 'password_confirmation' => 'a brand new secret',
        ])->assertRedirect('/login');
        $this->post('/login', ['email' => $user->email, 'password' => 'a brand new secret']);

        $this->get('/dashboard')->assertRedirect("/shops/{$this->shop->public_id}");
        $this->assertTrue($user->can('orders.update_status', $this->shop));
        $this->get($this->url)->assertForbidden();
    }

    public function test_an_address_that_has_an_account_is_refused(): void
    {
        $existing = User::factory()->masterAdmin()->create();

        $this->actingAs($this->shop->owner)->post($this->url, $this->form(['email' => $existing->email]))
            ->assertSessionHasErrors('email');
        Notification::assertNothingSent();
    }

    public function test_an_employee_without_the_permission_cannot_manage_anyone(): void
    {
        $this->actingAs($this->employee(EmployeePermission::ManagePricing)->user);
        $target = $this->employee();

        $this->get($this->url)->assertForbidden();
        $this->post($this->url, $this->form())->assertForbidden();
        $this->put("{$this->url}/{$target->public_id}", $this->form())->assertForbidden();
        $this->put("{$this->url}/{$target->public_id}/active", ['active' => false])->assertForbidden();
        $this->post("{$this->url}/{$target->public_id}/invitation")->assertForbidden();
    }

    public function test_a_manager_cannot_grant_more_than_they_have(): void
    {
        $manager = $this->employee(EmployeePermission::ManageEmployees, EmployeePermission::ManagePrinters);
        $this->actingAs($manager->user);

        foreach (['reports.view', 'employees.manage', 'files.download'] as $permission) {
            $this->post($this->url, $this->form(['permissions' => [$permission]]))->assertSessionHasErrors('permissions.0');
        }
        $this->post($this->url, $this->form(['permissions' => ['printers.manage']]))->assertSessionHasNoErrors();
    }

    public function test_a_manager_cannot_change_themselves_or_someone_with_more_access(): void
    {
        $manager = $this->employee(EmployeePermission::ManageEmployees);
        $stronger = $this->employee(EmployeePermission::ViewReports);
        $this->actingAs($manager->user);

        foreach ([$manager, $stronger] as $target) {
            $this->put("{$this->url}/{$target->public_id}", $this->form())->assertForbidden();
            $this->put("{$this->url}/{$target->public_id}/active", ['active' => false])->assertForbidden();
        }
    }

    public function test_another_shops_employee_or_branch_cannot_be_used(): void
    {
        [$foreignEmployee, $foreignBranch] = $this->platformWide(fn () => [
            ShopEmployee::factory()->create(), ShopBranch::factory()->create(),
        ]);
        $this->actingAs($this->shop->owner);

        $this->put("{$this->url}/{$foreignEmployee->public_id}", $this->form())->assertNotFound();
        $this->put("{$this->url}/{$foreignEmployee->public_id}/active", ['active' => false])->assertNotFound();
        $this->post($this->url, $this->form(['branch' => $foreignBranch->public_id]))->assertSessionHasErrors('branch');
        $this->assertDatabaseHas('shop_employees', ['id' => $foreignEmployee->id, 'is_active' => true]);
    }

    public function test_an_owner_edits_removes_and_restores_an_employee(): void
    {
        $employee = $this->employee();
        $branch = $this->platformWide(fn () => ShopBranch::factory()->for($this->shop)->create());
        $email = $employee->user->email;
        $this->actingAs($this->shop->owner);

        $this->put("{$this->url}/{$employee->public_id}", $this->form([
            'job_title' => 'Operator', 'branch' => $branch->public_id, 'permissions' => ['reports.view'], 'email' => 'changed@example.com',
        ]))->assertSessionHasNoErrors();
        $this->assertDatabaseHas('shop_employees', ['id' => $employee->id, 'job_title' => 'Operator', 'branch_id' => $branch->id]);
        $this->assertDatabaseHas('users', ['id' => $employee->user_id, 'name' => 'Sam', 'email' => $email]);
        $this->assertDatabaseHas('audit_logs', ['action' => 'employee.updated', 'shop_id' => $this->shop->id]);

        $this->put("{$this->url}/{$employee->public_id}/active", ['active' => false]);
        $this->assertFalse($employee->user->can('reports.view', $this->shop));
        $this->put("{$this->url}/{$employee->public_id}/active", ['active' => true]);
        $this->assertTrue($employee->user->can('reports.view', $this->shop));
    }

    public function test_an_invitation_is_only_resent_until_it_is_accepted(): void
    {
        $employee = $this->employee();
        $this->actingAs($this->shop->owner);

        $this->post("{$this->url}/{$employee->public_id}/invitation")->assertStatus(409);

        $employee->user->forceFill(['email_verified_at' => null])->save();
        $this->post("{$this->url}/{$employee->public_id}/invitation")->assertSessionHasNoErrors();
        Notification::assertSentTo($employee->user, AccountInvitation::class);
    }

    public function test_the_page_lists_only_this_shops_employees(): void
    {
        $this->platformWide(fn () => ShopEmployee::factory()->create());
        $employee = $this->employee();

        $this->actingAs($this->shop->owner)->get($this->url)->assertOk()->assertInertia(fn ($page) => $page
            ->component('Shop/Employees')->has('employees', 1)->where('employees.0.id', $employee->public_id)->has('grantable', 7));
    }
}
