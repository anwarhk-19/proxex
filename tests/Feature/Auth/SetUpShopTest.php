<?php

namespace Tests\Feature\Auth;

use App\Models\Shop;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\PendingCommand;
use Tests\TestCase;

class SetUpShopTest extends TestCase
{
    use RefreshDatabase;

    private function runWith(string $password): int
    {
        return $this->artisan('proxex:setup')
            ->expectsQuestion('Shop name', 'Corner Prints')
            ->expectsQuestion('Email', 'Ada@Example.com')
            ->expectsQuestion('Password (at least 12 characters)', $password)
            ->expectsQuestion('Password again', $password)
            ->run();
    }

    public function test_it_creates_a_shop_that_works_at_once(): void
    {
        $this->assertSame(0, $this->runWith('correct horse battery'));

        $this->post('/login', ['email' => 'ada@example.com', 'password' => 'correct horse battery'])->assertRedirect('/orders');
        $this->get('/orders')->assertOk()->assertInertia(fn ($page) => $page->where('shop.name', 'Corner Prints'));
        $token = $this->platformWide(fn () => Shop::query()->sole()->qrCode?->token);
        $this->get("/p/{$token}")->assertRedirect();
    }

    public function test_it_refuses_a_short_password(): void
    {
        $this->assertSame(1, $this->runWith('short'));
        $this->assertDatabaseCount('users', 0);
    }

    public function test_a_forgotten_password_can_be_replaced_from_the_terminal(): void
    {
        $owner = Shop::factory()->create()->owner;
        $answer = fn (string $password): PendingCommand => $this->artisan('proxex:password')
            ->expectsQuestion("New password for {$owner->email} (at least 12 characters)", $password)
            ->expectsQuestion('Password again', $password);

        $answer('short')->assertFailed();
        $answer('correct horse battery')->assertSuccessful();

        $this->post('/login', ['email' => $owner->email, 'password' => 'password'])->assertSessionHasErrors('email');
        $this->post('/login', ['email' => $owner->email, 'password' => 'correct horse battery'])->assertRedirect('/orders');
    }

    public function test_there_is_only_one_shop(): void
    {
        $this->artisan('proxex:setup --check')->assertFailed();
        Shop::factory()->create();

        $this->artisan('proxex:setup --check')->assertSuccessful();
        $this->artisan('proxex:setup')->assertFailed();
        $this->assertSame(1, User::query()->count());
    }
}
