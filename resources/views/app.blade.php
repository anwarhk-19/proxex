<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <title inertia>{{ config('app.name') }}</title>
        <link rel="icon" href="/favicon.svg" type="image/svg+xml">
        @vite(['resources/css/app.css', 'resources/js/app.ts', "resources/js/Pages/{$page['component']}.vue"])
        @if ($google = request()->attributes->get(App\Http\Middleware\OfferGoogleAds::ATTRIBUTE))
            <script nonce="{{ Vite::cspNonce() }}">(window.adsbygoogle = window.adsbygoogle || []).requestNonPersonalizedAds = 1;</script>
            <script async nonce="{{ Vite::cspNonce() }}" id="google-ads" crossorigin="anonymous" src="https://pagead2.googlesyndication.com/pagead/js/adsbygoogle.js?client={{ $google['publisher'] }}"></script>
        @endif
        @inertiaHead
    </head>
    <body>
        @inertia
    </body>
</html>
