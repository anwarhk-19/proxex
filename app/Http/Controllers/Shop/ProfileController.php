<?php

namespace App\Http\Controllers\Shop;

use App\Actions\SaveShopLogo;
use App\Billing\PlanLimits;
use App\Http\Requests\SaveShopProfileRequest;
use App\Models\Shop;
use App\Support\AuditLogger;
use App\Support\ShopData;
use App\Support\SubscriptionData;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class ProfileController
{
    public function __construct(private readonly AuditLogger $audit) {}

    public function edit(Shop $shop, PlanLimits $limits): Response
    {
        Gate::authorize('updateProfile', $shop);

        return Inertia::render('Shop/Profile', [
            'profile' => ShopData::profile($shop),
            'logo' => ShopData::logoUrl($shop),
            'subscription' => SubscriptionData::subscription($limits->subscription($shop)),
            'usage' => $limits->usage($shop),
            'timezones' => timezone_identifiers_list(),
        ]);
    }

    public function update(SaveShopProfileRequest $request, Shop $shop): RedirectResponse
    {
        DB::transaction(function () use ($request, $shop): void {
            $shop->update($request->validated());
            $this->audit->record('shop.profile_updated', $request->user(), $shop, $shop, ['fields' => array_keys($shop->getChanges())]);
        });

        return back()->with('notice', 'Changes saved.');
    }

    public function storeLogo(Request $request, Shop $shop, SaveShopLogo $logo): RedirectResponse
    {
        Gate::authorize('updateProfile', $shop);
        $request->validate(['logo' => ['required', 'file', 'max:2048']], ['logo.max' => 'Use an image smaller than 2 MB.']);

        /** @var UploadedFile $upload */
        $upload = $request->file('logo');
        $logo->handle($shop, $upload);
        $this->audit->record('shop.logo_changed', $request->user(), $shop, $shop);

        return back()->with('notice', 'Logo saved.');
    }

    public function destroyLogo(Request $request, Shop $shop, SaveShopLogo $logo): RedirectResponse
    {
        Gate::authorize('updateProfile', $shop);
        $logo->remove($shop);
        $this->audit->record('shop.logo_removed', $request->user(), $shop, $shop);

        return back()->with('notice', 'Logo removed.');
    }
}
