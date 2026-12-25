<?php

namespace App\Actions;

use App\Enums\ShopStatus;
use App\Enums\UserRole;
use App\Enums\UserStatus;
use App\Models\PlatformSetting;
use App\Models\PrintSetting;
use App\Models\Shop;
use App\Models\ShopBranch;
use App\Models\User;
use App\Support\AuditLogger;
use App\Tenancy\ShopContext;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** Creates a shop with everything it needs to run. It stays pending until it is activated. */
class CreateShop
{
    public function __construct(
        private readonly ShopContext $context,
        private readonly IssueQrCode $issueQrCode,
        private readonly SendInvitation $sendInvitation,
        private readonly AuditLogger $audit,
    ) {}

    /**
     * @param  array<string, mixed>  $profile
     * @param  array{name: string, email: string}  $owner
     */
    public function handle(User $admin, array $profile, array $owner): Shop
    {
        [$shop, $user] = DB::transaction(function () use ($admin, $profile, $owner): array {
            $user = User::query()->where('email', $owner['email'])->first() ?? $this->createOwner($owner);

            $shop = new Shop($profile);
            $shop->forceFill([
                'owner_id' => $user->id,
                'slug' => $this->uniqueSlug($shop->name),
                'status' => ShopStatus::Pending,
                'currency' => PlatformSetting::current()->currency,
            ])->save();

            $this->context->runFor($shop, function () use ($shop, $admin): void {
                ShopBranch::query()->create(['name' => 'Main branch', 'code' => 'MAIN', 'is_primary' => true, 'is_active' => true]);
                PrintSetting::query()->create();
                $this->issueQrCode->handle($admin, $shop);
            });

            $this->audit->record('shop.created', $admin, $shop, $shop);

            return [$shop->refresh(), $user];
        });

        if ($user->email_verified_at === null) {
            $this->sendInvitation->handle($user, $shop);
        }

        return $shop;
    }

    /** @param array{name: string, email: string} $owner */
    private function createOwner(array $owner): User
    {
        $user = new User($owner);
        $user->forceFill([
            // Unusable until the invitation is accepted.
            'password' => Str::random(64),
            'role' => UserRole::ShopOwner,
            'status' => UserStatus::Active,
        ])->save();

        return $user;
    }

    private function uniqueSlug(string $name): string
    {
        $slug = Str::limit(Str::slug($name) ?: 'shop', 200, '');

        return Shop::withTrashed()->where('slug', $slug)->exists() ? $slug.'-'.Str::lower(Str::random(8)) : $slug;
    }
}
