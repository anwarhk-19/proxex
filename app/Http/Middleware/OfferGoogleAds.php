<?php

namespace App\Http\Middleware;

use App\Models\PlatformSetting;
use App\Ordering\CustomerSessions;
use Closure;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

/**
 * Google does not allow its ads inside a frame, so its code runs in the page itself
 * and could read whatever that page can reach. It is therefore only used on routes
 * without documents, and only for a visitor who is not signed in and has no print
 * session open. Never add this to a route that shows anything private.
 */
class OfferGoogleAds
{
    public const ATTRIBUTE = 'google_ads';

    public function __construct(private readonly CustomerSessions $sessions) {}

    public function handle(Request $request, Closure $next): Response
    {
        $settings = PlatformSetting::current();

        if ($settings->google_publisher === null || $settings->google_slot === null || $request->user() !== null || $this->sessions->hasAny($request)) {
            return $next($request);
        }

        // A full page load, so Google's code never enters a page that was opened without it.
        if ($request->inertia()) {
            return Inertia::location($request->fullUrl());
        }

        $google = ['publisher' => $settings->google_publisher, 'slot' => $settings->google_slot];
        $request->attributes->set(self::ATTRIBUTE, $google);
        Inertia::share('google', $google);

        $response = $next($request);
        // The Back button must not bring this page back for someone who has files open by then.
        $response->headers->set('Cache-Control', 'no-store, private');

        return $response;
    }
}
