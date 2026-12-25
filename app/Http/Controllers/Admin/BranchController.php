<?php

namespace App\Http\Controllers\Admin;

use App\Billing\PlanLimits;
use App\Http\Requests\SaveBranchRequest;
use App\Models\Shop;
use App\Models\ShopBranch;
use App\Support\AuditLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Branches are created and closed by the Master Admin. Nothing is deleted, because orders refer to them. */
class BranchController
{
    public function __construct(private readonly AuditLogger $audit, private readonly PlanLimits $limits) {}

    public function store(SaveBranchRequest $request, Shop $shop): RedirectResponse
    {
        DB::transaction(function () use ($request, $shop): void {
            $this->limits->ensureRoomForBranch($shop, 'name');
            $branch = ShopBranch::query()->create([...$request->validated(), 'is_primary' => false, 'is_active' => true]);
            $this->audit->record('branch.created', $request->user(), $shop, $branch);
        });

        return back()->with('notice', 'Branch added.');
    }

    public function update(SaveBranchRequest $request, Shop $shop, ShopBranch $branch): RedirectResponse
    {
        DB::transaction(function () use ($request, $shop, $branch): void {
            $branch->update($request->validated());
            $this->audit->record('branch.updated', $request->user(), $shop, $branch);
        });

        return back()->with('notice', 'Changes saved.');
    }

    public function setActive(Request $request, Shop $shop, ShopBranch $branch): RedirectResponse
    {
        $active = (bool) $request->validate(['active' => ['required', 'boolean']])['active'];

        DB::transaction(function () use ($request, $shop, $branch, $active): void {
            $branch = ShopBranch::query()->lockForUpdate()->findOrFail($branch->id);
            abort_if($branch->is_primary && ! $active, 409);

            if ($active && ! $branch->is_active) {
                $this->limits->ensureRoomForBranch($shop);
            }

            $branch->update(['is_active' => $active]);
            $this->audit->record($active ? 'branch.opened' : 'branch.closed', $request->user(), $shop, $branch);
        });

        return back()->with('notice', $active ? 'Branch opened.' : 'Branch closed.');
    }

    public function makePrimary(Request $request, Shop $shop, ShopBranch $branch): RedirectResponse
    {
        DB::transaction(function () use ($request, $shop, $branch): void {
            $branches = ShopBranch::query()->lockForUpdate()->get();
            $branch = $branches->firstWhere('id', $branch->id);
            abort_if($branch === null || ! $branch->is_active, 409);

            // The old one goes first: the database allows one primary branch at a time.
            $branches->where('is_primary', true)->each(fn (ShopBranch $old) => $old->update(['is_primary' => false]));
            $branch->update(['is_primary' => true]);
            $this->audit->record('branch.made_primary', $request->user(), $shop, $branch);
        });

        return back()->with('notice', 'Primary branch changed.');
    }
}
