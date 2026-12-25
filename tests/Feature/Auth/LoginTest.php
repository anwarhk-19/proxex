<?php

namespace Tests\Feature\Auth;

use App\Models\AuditLog;
use App\Models\Shop;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class LoginTest extends TestCase
{
    use RefreshDatabase;

    public function test_signing_in_opens_the_orders_and_signing_out_closes_them(): void
    {
        $owner = Shop::factory()->create()->owner;

        $this->get('/orders')->assertRedirect('/login');
        $this->post('/login', ['email' => $owner->email, 'password' => 'password'])->assertRedirect('/orders');
        $this->get('/orders')->assertOk()->assertHeader('Cache-Control', 'no-store, private');
        $this->assertNotNull($owner->fresh()?->last_login_at);

        $this->post('/logout')->assertRedirect('/login');
        $this->assertGuest();
        $this->get('/orders')->assertRedirect('/login');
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
        $this->post('/login', ['email' => $user->email, 'password' => 'password'])->assertRedirect('/orders');
    }

    public function test_changing_the_password_needs_the_current_one_and_ends_other_sessions(): void
    {
        $user = Shop::factory()->create()->owner;
        $this->post('/login', ['email' => $user->email, 'password' => 'password']);
        $this->get('/settings')->assertOk();
        $new = ['password' => 'a much longer secret', 'password_confirmation' => 'a much longer secret'];

        $this->put('/settings/password', ['current_password' => 'wrong', ...$new])->assertSessionHasErrors('current_password');
        $this->put('/settings/password', ['current_password' => 'password', 'password' => 'short', 'password_confirmation' => 'short'])
            ->assertSessionHasErrors('password');
        $this->put('/settings/password', ['current_password' => 'password', ...$new])->assertSessionHasNoErrors();
        $this->get('/settings')->assertOk();

        // The same change made from another device leaves this session with an old hash.
        $user->fresh()?->forceFill(['password' => Hash::make('changed on another device')])->save();
        $this->app['auth']->forgetGuards();
        $this->get('/settings')->assertRedirect('/login');
    }
}
