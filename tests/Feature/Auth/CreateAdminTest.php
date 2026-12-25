<?php

namespace Tests\Feature\Auth;

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Tests\TestCase;

class CreateAdminTest extends TestCase
{
    use RefreshDatabase;

    private function runWith(string $password): int
    {
        return $this->artisan('proxex:create-admin')
            ->expectsQuestion('Name', 'Ada')
            ->expectsQuestion('Email', 'Ada@Example.com')
            ->expectsQuestion('Password (at least 12 characters)', $password)
            ->expectsQuestion('Password again', $password)
            ->run();
    }

    public function test_it_creates_an_admin_who_can_sign_in(): void
    {
        $this->assertSame(0, $this->runWith('correct horse battery'));

        $this->assertSame(UserRole::MasterAdmin, User::query()->where('email', 'ada@example.com')->firstOrFail()->role);
        $this->assertTrue(Auth::validate(['email' => 'ada@example.com', 'password' => 'correct horse battery']));
        $this->assertDatabaseHas('audit_logs', ['action' => 'admin.created']);
    }

    public function test_it_refuses_a_short_password(): void
    {
        $this->assertSame(1, $this->runWith('short'));
        $this->assertDatabaseCount('users', 0);
    }
}
