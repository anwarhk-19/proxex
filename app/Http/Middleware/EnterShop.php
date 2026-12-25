<?php

namespace App\Http\Middleware;

use App\Models\PrintOrder;
use App\Models\User;
use App\Tenancy\ShopContext;
use Closure;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

/**
 * Opens the signed-in person's own shop. Runs before route model binding, so
 * orders and files in the URL are only ever looked up inside this shop.
 */
class EnterShop
{
    public function __construct(private readonly ShopContext $context) {}

    public function handle(Request $request, Closure $next): Response
    {
        /** @var User $user */
        $user = $request->user();
        $shop = $user->shop ?? abort(404);
        $this->context->enter($shop);

        Inertia::share([
            'shop' => ['name' => $shop->name],
            'waiting' => fn () => PrintOrder::query()->waiting()->count(),
        ]);

        $response = $next($request);
        // Keeps these pages out of the Back button after signing out on a shared computer.
        $response->headers->set('Cache-Control', 'no-store, private');

        return $response;
    }
}
