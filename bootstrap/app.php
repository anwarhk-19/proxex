<?php

use App\Http\Middleware\EnsureActiveUser;
use App\Http\Middleware\EnsureMasterAdmin;
use App\Http\Middleware\EnterPrintSession;
use App\Http\Middleware\EnterShop;
use App\Http\Middleware\EnterShopAsAdmin;
use App\Http\Middleware\HandleInertiaRequests;
use App\Http\Middleware\OfferGoogleAds;
use App\Http\Middleware\SecurityHeaders;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Session\Middleware\AuthenticateSession;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withBroadcasting(__DIR__.'/../routes/channels.php', ['middleware' => ['web', 'signed-in', 'throttle:120,1']])
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->append(SecurityHeaders::class);
        $middleware->web(append: [HandleInertiaRequests::class]);

        $middleware->group('signed-in', ['auth', AuthenticateSession::class, EnsureActiveUser::class]);
        $middleware->alias(['master-admin' => EnsureMasterAdmin::class, 'shop' => EnterShop::class, 'admin-shop' => EnterShopAsAdmin::class, 'print-session' => EnterPrintSession::class, 'google-ads' => OfferGoogleAds::class]);
        $middleware->redirectGuestsTo(fn () => route('login'));
        $middleware->redirectUsersTo(fn () => route('dashboard'));

        // The shop must be known before other models in the URL are looked up.
        $middleware->prependToPriorityList(SubstituteBindings::class, EnsureActiveUser::class);
        $middleware->prependToPriorityList(SubstituteBindings::class, EnsureMasterAdmin::class);
        $middleware->prependToPriorityList(SubstituteBindings::class, EnterShopAsAdmin::class);
        $middleware->prependToPriorityList(SubstituteBindings::class, EnterShop::class);
        $middleware->prependToPriorityList(SubstituteBindings::class, EnterPrintSession::class);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // Show the branded error page without any internal detail. In debug mode,
        // server errors keep Laravel's own page so developers see the cause.
        $exceptions->respond(function (Response $response, Throwable $e, Request $request) {
            $status = $response->getStatusCode();
            $handled = in_array($status, [403, 404, 410, 413, 419, 429, 503], true)
                || ($status === 500 && ! config('app.debug'));

            if (! $handled || ($request->expectsJson() && ! $request->inertia())) {
                return $response;
            }

            // Unknown URLs never reach the web middleware, so give the page its shared data here.
            $inertia = app(HandleInertiaRequests::class);
            Inertia::version(fn () => $inertia->version($request));
            Inertia::share($inertia->share($request));

            $page = Inertia::render('Error', ['status' => $status])->toResponse($request);
            $page->setStatusCode($status);

            if ($response->headers->has('Retry-After')) {
                $page->headers->set('Retry-After', $response->headers->get('Retry-After'));
            }

            return $page;
        });
    })->create();
