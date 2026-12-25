<?php

namespace App\Http\Middleware;

use App\Models\Shop;
use App\Ordering\CustomerSessions;
use App\Tenancy\ShopContext;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Routing\Route;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

/**
 * Lets a customer into their own temporary session and nothing else.
 *
 * The id in the URL is not a secret and grants nothing. Access needs the token
 * from this browser's cookie. Runs before route model binding, and the routes
 * use scoped bindings, so files are only ever looked up inside this session.
 */
class EnterPrintSession
{
    public function __construct(
        private readonly CustomerSessions $sessions,
        private readonly ShopContext $context,
    ) {}

    public function handle(Request $request, Closure $next): Response
    {
        /** @var Route $route */
        $route = $request->route();
        $session = $this->sessions->authenticate($request, (string) $route->parameter('printSession'));
        $shop = $session === null ? null : Shop::query()->find($session->shop_id);

        if ($session === null || $shop === null) {
            abort_if($request->expectsJson() && ! $request->inertia(), 410);

            return Inertia::render('Customer/Ended')->toResponse($request)->setStatusCode(410);
        }

        $route->setParameter('printSession', $session);
        $this->context->enter($shop);
        $session->setRelation('shop', $shop);

        $response = $next($request);
        $response->headers->set('Cache-Control', 'no-store, private');
        $response->headers->set('X-Robots-Tag', 'noindex');

        return $response;
    }
}
