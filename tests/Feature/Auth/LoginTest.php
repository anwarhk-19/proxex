<?php

namespace Tests\Feature\Auth;

use App\Enums\UserStatus;
use App\Models\AuditLog;
use App\Models\Shop;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class LoginTest extends TestCase
{
    use RefreshDatabase;

    public function test_each_role_lands_in_the_right_place(): void
    {
        $admin = User::factory()->masterAdmin()->create();
        $shop = Shop::factory()->create();

        $this->post('/login', ['email' => $admin->email, 'password' => 'password'])->assertRedirect('/dashboard');
        $this->get('/dashboard')->assertRedirect('/admin');
        $this->post('/logout')->assertRedirect('/login');
        $this->assertGuest();

        $this->post('/login', ['email' => $shop->owner->email, 'password' => 'password']);
        $this->get('/dashboard')->assertRedirect("/shops/{$shop->public_id}");
        $this->assertNotNull($shop->owner->fresh()?->last_login_at);
    }

    public function test_the_session_id_changes_on_sign_in(): void
    {
        $user = User::factory()->create();
        $this->get('/login');
        $before = session()->getId();

        $this->post('/login', ['email' => $user->email, 'password' => 'password']);

        $this->assertNotSame($before, session()->getId());
    }

    public function test_wrong_password_and_unknown_address_get_the_same_answer(): void
    {
        $user = User::factory()->create();

        foreach ([$user->email, 'nobody@example.com'] as $email) {
            $this->post('/login', ['email' => $email, 'password' => 'wrong'])
                ->assertSessionHasErrors(['email' => __('auth.failed')]);
        }

        $this->assertGuest();
        $logs = $this->platformWide(fn () => AuditLog::query()->where('action', 'auth.login_failed')->get());
        $this->assertCount(2, $logs);
        $this->assertStringNotContainsString('nobody@example.com', $logs->toJson());
        $this->assertSame('127.0.0.1', $logs[0]->ip_address);
    }

    public function test_repeated_failures_are_blocked_even_with_the_right_password(): void
    {
        $user = User::factory()->create();

        for ($i = 0; $i < 5; $i++) {
            $this->post('/login', ['email' => $user->email, 'password' => 'wrong']);
        }

        $this->postJson('/login', ['email' => $user->email, 'password' => 'password'])->assertStatus(429);
        $this->assertGuest();

        $this->travel(61)->seconds();
        $this->post('/login', ['email' => $user->email, 'password' => 'password'])->assertRedirect('/dashboard');
    }

    public function test_suspension_is_only_revealed_with_the_right_password(): void
    {
        $user = User::factory()->create(['status' => UserStatus::Suspended]);

        $this->post('/login', ['email' => $user->email, 'password' => 'wrong'])->assertSessionHasErrors(['email' => __('auth.failed')]);
        $this->post('/login', ['email' => $user->email, 'password' => 'password'])->assertSessionHasErrors(['email' => __('auth.suspended')]);
        $this->assertGuest();
    }

    public function test_suspending_an_account_ends_its_session(): void
    {
        $user = User::factory()->masterAdmin()->create();
        $this->actingAs($user)->get('/admin')->assertOk()->assertHeader('Cache-Control', 'no-store, private');

        $user->forceFill(['status' => UserStatus::Suspended])->save();

        $this->get('/admin')->assertRedirect('/login');
        $this->assertGuest();
    }

    public function test_changing_the_password_needs_the_current_one_and_ends_other_sessions(): void
    {
        $user = User::factory()->create();
        $this->post('/login', ['email' => $user->email, 'password' => 'password']);
        $this->get('/account')->assertOk();
        $new = ['password' => 'a much longer secret', 'password_confirmation' => 'a much longer secret'];

        $this->put('/account/password', ['current_password' => 'wrong', ...$new])->assertSessionHasErrors('current_password');
        $this->put('/account/password', ['current_password' => 'password', 'password' => 'short', 'password_confirmation' => 'short'])
            ->assertSessionHasErrors('password');
        $this->put('/account/password', ['current_password' => 'password', ...$new])->assertSessionHasNoErrors();
        $this->get('/account')->assertOk();

        // The same change made from another device leaves this session with an old hash.
        $user->fresh()?->forceFill(['password' => Hash::make('changed on another device')])->save();
        $this->app['auth']->forgetGuards();
        $this->get('/account')->assertRedirect('/login');
    }

    public function test_an_account_page_cannot_change_role_status_or_email(): void
    {
        $user = User::factory()->employee()->create(['email' => 'me@example.com']);

        $this->actingAs($user)->put('/account', [
            'name' => 'New name', 'email' => 'other@example.com', 'role' => 'master_admin', 'status' => 'suspended',
        ])->assertSessionHasNoErrors();

        $this->assertDatabaseHas('users', [
            'id' => $user->id, 'name' => 'New name', 'email' => 'me@example.com', 'role' => 'shop_employee', 'status' => 'active',
        ]);
    }
}
