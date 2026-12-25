<?php

namespace App\Http\Controllers;

use App\Enums\UserRole;
use App\Models\Shop;
use App\Models\ShopEmployee;
use App\Models\User;
use App\Tenancy\ShopContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Inertia\Inertia;
use Inertia\Response;

/** Sends each person to the right place after signing in. */
class DashboardController
{
    public function __invoke(Request $request, ShopContext $context): RedirectResponse|Response
    {
        /** @var User $user */
        $user = $request->user();

        if ($user->role === UserRole::MasterAdmin) {
            return redirect()->route('admin.home');
        }

        $shops = $this->shopsFor($user, $context);

        if ($shops->count() === 1) {
            return redirect()->route('shop.home', $shops->first());
        }

        return Inertia::render('ChooseShop', [
            'shops' => $shops->map(fn (Shop $shop) => ['id' => $shop->public_id, 'name' => $shop->name, 'city' => $shop->city]),
        ]);
    }

    /** @return Collection<int, Shop> */
    private function shopsFor(User $user, ShopContext $context): Collection
    {
        if ($user->role === UserRole::ShopOwner) {
            return Shop::query()->where('owner_id', $user->id)->orderBy('name')->get();
        }

        $shopIds = $context->runPlatformWide(fn () => ShopEmployee::query()
            ->where('user_id', $user->id)->where('is_active', true)->pluck('shop_id'));

        return Shop::query()->whereKey($shopIds)->orderBy('name')->get();
    }
}
