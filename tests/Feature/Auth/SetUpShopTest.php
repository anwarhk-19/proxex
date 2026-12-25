<?php

namespace Tests\Feature\Auth;

use App\Models\Shop;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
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

    public function test_there_is_only_one_shop(): void
    {
        Shop::factory()->create();

        $this->artisan('proxex:setup')->assertFailed();
        $this->assertSame(1, User::query()->count());
    }
}
