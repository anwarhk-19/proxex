<?php

namespace App\Http\Middleware;

use App\Access\ShopMembership;
use App\Enums\ShopStatus;
use App\Models\PlatformSetting;
use App\Models\Shop;
use App\Models\User;
use App\Ordering\OrderList;
use App\Ordering\ShopOrders;
use App\Support\LiveConnection;
use App\Tenancy\ShopContext;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Routing\Route;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

/**
 * Opens the shop named in the URL for one of its members.
 *
 * Runs before route model binding, so every other model in the URL is looked
 * up inside this shop only. Other people get a 404, which does not reveal
 * whether the shop exists.
 */
class EnterShop
{
    public function __construct(private readonly ShopContext $context) {}

    public function handle(Request $request, Closure $next): Response
    {
        /** @var Route $route */
        $route = $request->route();
        /** @var User $user */
        $user = $request->user();

        $shop = Shop::query()->where('public_id', $route->parameter('shop'))->first();
        $membership = $shop === null ? null : ShopMembership::find($user, $shop);
        abort_if($membership === null, 404);

        $summary = ['id' => $membership->shop->public_id, 'name' => $membership->shop->name];

        Inertia::share('support', fn () => PlatformSetting::current()->support());

        if ($membership->shop->status === ShopStatus::Suspended) {
            return Inertia::render('Shop/Suspended', [
                'shop' => $summary,
                'reason' => $membership->isOwner() ? $shop->suspension_reason : null,
            ])
                ->toResponse($request)
                ->setStatusCode(403);
        }

        $route->setParameter('shop', $membership->shop);
        $this->context->enter($membership->shop);
        Inertia::share([
            'shop' => $summary,
            'permissions' => $membership->permissions(),
            'isOwner' => $membership->isOwner(),
            'newOrders' => fn () => (new ShopOrders($membership))->in(OrderList::New)->count(),
            'live' => LiveConnection::describe($request, LiveConnection::shopChannel($membership->shop, $membership->employee?->branch), '/broadcasting/auth'),
        ]);

        return $next($request);
    }
}
