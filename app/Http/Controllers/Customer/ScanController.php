<?php

namespace App\Http\Controllers\Customer;

use App\Ads\AdPicker;
use App\Enums\QrCodeStatus;
use App\Models\QrCode;
use App\Ordering\CustomerSessions;
use App\Ordering\ShopAvailability;
use App\Support\ShopData;
use App\Tenancy\ShopContext;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

/** The address behind a shop's printed QR code. Gives the visitor their own temporary session. */
class ScanController
{
    public function __invoke(
        Request $request,
        string $token,
        ShopContext $context,
        CustomerSessions $sessions,
        ShopAvailability $availability,
        AdPicker $ads,
    ): Response {
        // The token is what tells us the shop, so this lookup cannot be limited to one yet.
        $code = $context->runPlatformWide(fn () => QrCode::query()
            ->with(['shop', 'branch'])
            ->where('token', $token)
            ->where('status', QrCodeStatus::Active)
            ->first());

        // Wrong, revoked and deleted all look the same from outside.
        if ($code === null || $code->shop === null) {
            abort(404);
        }

        $shop = $code->shop;
        $context->enter($shop);

        // Only a count and a time. Nothing about the visitor is kept.
        QrCode::query()->whereKey($code->id)->toBase()
            ->update(['scan_count' => DB::raw('scan_count + 1'), 'last_scanned_at' => now()]);

        // Someone who already has files here can always get back to them, even when the shop has closed.
        $session = $sessions->resume($request, $code);

        if ($session !== null) {
            $response = redirect()->route('customer.show', $session);
        } elseif ($availability->isOpen($shop, $code->branch_id)) {
            [$session, $cookie] = $sessions->start($code);
            $response = redirect()->route('customer.show', $session)->withCookie($cookie);
        } else {
            $response = Inertia::render('Customer/Closed', [
                'card' => ShopData::publicCard($shop),
                'branch' => $code->branch?->name,
                'ad' => $ads->pick($shop),
            ])->toResponse($request);
        }

        $response->headers->set('Cache-Control', 'no-store, private');
        $response->headers->set('X-Robots-Tag', 'noindex');

        return $response;
    }
}
