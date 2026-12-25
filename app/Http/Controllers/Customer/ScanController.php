<?php

namespace App\Http\Controllers\Customer;

use App\Enums\QrCodeStatus;
use App\Enums\ShopStatus;
use App\Models\PrivacySetting;
use App\Models\QrCode;
use App\Support\ShopData;
use App\Tenancy\ShopContext;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

/** The page behind a shop's printed QR code. */
class ScanController
{
    public function __invoke(Request $request, string $token, ShopContext $context): Response
    {
        // The token is what tells us the shop, so this lookup cannot be limited to one yet.
        $code = $context->runPlatformWide(fn () => QrCode::query()
            ->with(['shop.printSettings', 'branch'])
            ->where('token', $token)
            ->where('status', QrCodeStatus::Active)
            ->first());

        // Wrong, revoked and deleted all look the same from outside.
        if ($code === null || $code->shop === null) {
            abort(404);
        }

        $shop = $code->shop;
        $isOpen = $shop->status === ShopStatus::Active
            && ($shop->printSettings->accepts_orders ?? false)
            && ($code->branch_id === null || $code->branch?->is_active);

        // Only a count and a time. Nothing about the visitor is kept.
        $context->runFor($shop, fn () => QrCode::query()->whereKey($code->id)->toBase()
            ->update(['scan_count' => DB::raw('scan_count + 1'), 'last_scanned_at' => now()]));

        $policy = PrivacySetting::current();

        $response = Inertia::render('Customer/Shop', [
            'card' => ShopData::publicCard($shop),
            'branch' => $code->branch?->name,
            'isOpen' => $isOpen,
            'retention' => [
                'afterPrint' => $policy->after_print_minutes->value,
                'unprinted' => $policy->unprinted_minutes->value,
            ],
        ])->toResponse($request);

        $response->headers->set('Cache-Control', 'no-store, private');
        $response->headers->set('X-Robots-Tag', 'noindex');

        return $response;
    }
}
