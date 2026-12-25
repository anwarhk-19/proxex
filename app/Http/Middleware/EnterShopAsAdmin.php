<?php

namespace App\Http\Middleware;

use App\Models\Shop;
use App\Tenancy\ShopContext;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Routing\Route;
use Symfony\Component\HttpFoundation\Response;

/**
 * Opens one shop's settings for the Master Admin, so nested models in the URL
 * must belong to that shop. It gives no access to orders or documents: their
 * policies ask for shop membership, which the Master Admin never has.
 */
class EnterShopAsAdmin
{
    public function __construct(private readonly ShopContext $context) {}

    public function handle(Request $request, Closure $next): Response
    {
        /** @var Route $route */
        $route = $request->route();
        $shop = Shop::query()->where('public_id', $route->parameter('shop'))->firstOrFail();

        $route->setParameter('shop', $shop);
        $this->context->enter($shop);

        return $next($request);
    }
}
