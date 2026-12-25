<?php

namespace App\Http\Controllers\Admin;

use App\Actions\CreateShop;
use App\Actions\SendInvitation;
use App\Billing\PlanLimits;
use App\Enums\QrCodeStatus;
use App\Enums\ShopStatus;
use App\Http\Requests\CreateShopRequest;
use App\Http\Requests\SaveShopProfileRequest;
use App\Models\Plan;
use App\Models\PlatformSetting;
use App\Models\QrCode;
use App\Models\Shop;
use App\Models\ShopBranch;
use App\Models\ShopEmployee;
use App\Models\Subscription;
use App\Models\User;
use App\Support\AuditLogger;
use App\Support\ShopData;
use App\Support\SubscriptionData;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class ShopController
{
    public function __construct(private readonly AuditLogger $audit) {}

    public function index(Request $request): Response
    {
        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'status' => ['nullable', Rule::enum(ShopStatus::class)],
        ]);
        $search = $filters['search'] ?? null;
        $like = '%'.addcslashes((string) $search, '%_\\').'%';

        return Inertia::render('Admin/Shops/Index', [
            'filters' => ['search' => $search, 'status' => $filters['status'] ?? null],
            'shops' => Shop::query()->with('owner')
                ->when($filters['status'] ?? null, fn ($query, $status) => $query->where('status', $status))
                ->when($search, fn ($query) => $query->where(fn ($query) => $query
                    ->where('name', 'like', $like)
                    ->orWhere('city', 'like', $like)
                    ->orWhereHas('owner', fn ($owner) => $owner->where('name', 'like', $like)->orWhere('email', 'like', $like))))
                ->orderBy('name')->orderBy('id')
                ->paginate(20)->withQueryString()
                ->through(fn (Shop $shop) => [
                    'id' => $shop->public_id,
                    'name' => $shop->name,
                    'city' => $shop->city,
                    'status' => $shop->status->value,
                    'owner' => $shop->owner->name,
                ]),
        ]);
    }

    public function create(): Response
    {
        return Inertia::render('Admin/Shops/Create', ['timezones' => timezone_identifiers_list(), 'timezone' => PlatformSetting::current()->timezone]);
    }

    public function store(CreateShopRequest $request, CreateShop $create): RedirectResponse
    {
        $data = $request->validated();
        $shop = $create->handle(
            $this->admin($request),
            collect($data)->except(['owner_name', 'owner_email'])->all(),
            ['name' => $data['owner_name'], 'email' => $data['owner_email']],
        );

        return redirect()->route('admin.shops.show', $shop)->with('notice', 'Shop created. Activate it when it is ready to take orders.');
    }

    public function show(Shop $shop, PlanLimits $limits): Response
    {
        return Inertia::render('Admin/Shops/Show', [
            'details' => [
                'id' => $shop->public_id,
                'status' => $shop->status->value,
                'suspensionReason' => $shop->suspension_reason,
                'createdAt' => $shop->created_at?->toIso8601String(),
            ],
            'profile' => ShopData::profile($shop),
            'owner' => [
                'name' => $shop->owner->name,
                'email' => $shop->owner->email,
                'hasJoined' => $shop->owner->email_verified_at !== null,
            ],
            'counts' => [
                'employees' => ShopEmployee::query()->where('is_active', true)->count(),
                'qrCodes' => QrCode::query()->where('status', QrCodeStatus::Active)->count(),
            ],
            'subscription' => SubscriptionData::subscription(Subscription::query()->live()->with('plan')->first()),
            'usage' => $limits->usage($shop),
            'plans' => Plan::query()->where('is_active', true)->orderBy('price_minor')->get()->map(SubscriptionData::plan(...)),
            'trialDays' => PlatformSetting::current()->trial_days,
            'branches' => ShopBranch::query()->orderByDesc('is_primary')->orderBy('name')->get()
                ->map(fn (ShopBranch $branch) => [
                    'id' => $branch->public_id,
                    'name' => $branch->name,
                    'code' => $branch->code,
                    'phone' => $branch->phone,
                    'address' => $branch->address,
                    'isPrimary' => $branch->is_primary,
                    'isActive' => $branch->is_active,
                ]),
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

    public function activate(Request $request, Shop $shop): RedirectResponse
    {
        abort_if($shop->status === ShopStatus::Active, 409);

        DB::transaction(function () use ($request, $shop): void {
            $shop->forceFill([
                'status' => ShopStatus::Active,
                'activated_at' => $shop->activated_at ?? now(),
                'suspended_at' => null,
                'suspension_reason' => null,
            ])->save();
            $this->audit->record('shop.activated', $request->user(), $shop, $shop);
        });

        return back()->with('notice', 'Shop activated.');
    }

    public function suspend(Request $request, Shop $shop): RedirectResponse
    {
        $data = $request->validate(['reason' => ['required', 'string', 'max:255']]);
        abort_if($shop->status === ShopStatus::Suspended, 409);

        DB::transaction(function () use ($request, $shop, $data): void {
            $shop->forceFill([
                'status' => ShopStatus::Suspended,
                'suspended_at' => now(),
                'suspension_reason' => $data['reason'],
            ])->save();
            $this->audit->record('shop.suspended', $request->user(), $shop, $shop, ['reason' => $data['reason']]);
        });

        return back()->with('notice', 'Shop suspended.');
    }

    public function resendInvitation(Request $request, Shop $shop, SendInvitation $invitation): RedirectResponse
    {
        abort_if($shop->owner->email_verified_at !== null, 409);

        $invitation->handle($shop->owner, $shop);
        $this->audit->record('shop.owner_invitation_resent', $request->user(), $shop, $shop);

        return back()->with('notice', 'Invitation sent again.');
    }

    private function admin(Request $request): User
    {
        /** @var User */
        return $request->user();
    }
}
