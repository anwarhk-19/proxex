<?php

namespace App\Http\Middleware;

use App\Support\LiveConnection;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Vite;
use Symfony\Component\HttpFoundation\Response;

class SecurityHeaders
{
    public function handle(Request $request, Closure $next): Response
    {
        $nonce = Vite::useCspNonce();

        $response = $next($request);

        $headers = $response->headers;
        $headers->set('X-Content-Type-Options', 'nosniff');
        $google = $request->attributes->has(OfferGoogleAds::ATTRIBUTE);

        if (! $headers->has('X-Frame-Options')) {
            $headers->set('X-Frame-Options', 'DENY');
        }

        // Customer page addresses contain a shop token, so never send them to other sites.
        if (! $headers->has('Referrer-Policy')) {
            $headers->set('Referrer-Policy', $google ? 'strict-origin-when-cross-origin' : 'same-origin');
        }

        $headers->set('Permissions-Policy', 'camera=(), microphone=(), geolocation=()');
        $headers->set('Cross-Origin-Opener-Policy', 'same-origin');
        $headers->set('Cross-Origin-Resource-Policy', 'same-origin');

        if ($request->isSecure()) {
            $headers->set('Strict-Transport-Security', 'max-age=31536000; includeSubDomains');
        }

        // Vite's dev server runs on another origin and injects scripts, so it cannot work under this policy.
        if (! Vite::isRunningHot() && ! $headers->has('Content-Security-Policy')) {
            $headers->set('Content-Security-Policy', implode('; ', $google ? $this->withGoogle($nonce) : [
                "default-src 'self'",
                // PDF.js uses WebAssembly to decode some images and colours.
                "script-src 'self' 'nonce-{$nonce}' 'wasm-unsafe-eval'",
                "style-src 'self' 'unsafe-inline'",
                "img-src 'self' data: blob:",
                "font-src 'self'",
                trim("connect-src 'self' ".LiveConnection::origin($request)),
                "worker-src 'self' blob:",
                "object-src 'none'",
                "base-uri 'self'",
                "form-action 'self'",
                "frame-ancestors 'none'",
            ]));
        }

        return $response;
    }

    /**
     * The policy Google asks for. The domains its ads load from change, so it only supports
     * trusting its first script by nonce. See OfferGoogleAds for the pages that get this.
     *
     * @return list<string>
     */
    private function withGoogle(string $nonce): array
    {
        return [
            "default-src 'self' https: data: blob:",
            "script-src 'nonce-{$nonce}' 'strict-dynamic' 'unsafe-inline' 'unsafe-eval' https:",
            "style-src 'self' 'unsafe-inline' https:",
            "object-src 'none'",
            "base-uri 'none'",
            "form-action 'self'",
            "frame-ancestors 'none'",
        ];
    }
}
