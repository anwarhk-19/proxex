<?php

namespace App\Http\Controllers\Shop;

use App\Access\ShopMembership;
use App\Actions\InviteEmployee;
use App\Actions\SendInvitation;
use App\Billing\PlanLimits;
use App\Enums\EmployeePermission;
use App\Http\Requests\SaveEmployeeRequest;
use App\Models\Shop;
use App\Models\ShopBranch;
use App\Models\ShopEmployee;
use App\Models\User;
use App\Policies\ShopEmployeePolicy;
use App\Support\AuditLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class EmployeeController
{
    public function __construct(private readonly AuditLogger $audit) {}

    public function index(Request $request, Shop $shop): Response
    {
        Gate::authorize('viewAny', [ShopEmployee::class, $shop]);

        /** @var User $user */
        $user = $request->user();
        $manager = ShopMembership::active($user, $shop);

        return Inertia::render('Shop/Employees', [
            'employees' => ShopEmployee::query()->with(['user', 'branch'])->orderByDesc('is_active')->orderBy('id')->get()
                ->map(fn (ShopEmployee $employee) => [
                    'id' => $employee->public_id,
                    'name' => $employee->user->name,
                    'email' => $employee->user->email,
                    'jobTitle' => $employee->job_title,
                    'branch' => $employee->branch === null ? null : [
                        'id' => $employee->branch->public_id, 'name' => $employee->branch->name,
                    ],
                    'permissions' => $employee->permissions->map->value->values(),
                    'isActive' => $employee->is_active,
                    'hasJoined' => $employee->user->email_verified_at !== null,
                    'canEdit' => $user->can('update', $employee),
                ]),
            'branches' => ShopBranch::query()->where('is_active', true)->orderBy('name')->get()
                ->map(fn (ShopBranch $branch) => ['id' => $branch->public_id, 'name' => $branch->name]),
            'grantable' => collect(EmployeePermission::cases())
                ->filter(fn (EmployeePermission $permission) => $manager !== null && ShopEmployeePolicy::mayGrant($manager, $permission))
                ->map(fn (EmployeePermission $permission) => ['value' => $permission->value, 'label' => $permission->label()])
                ->values(),
        ]);
    }

    public function store(SaveEmployeeRequest $request, Shop $shop, InviteEmployee $invite): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $invite->handle($actor, $shop, [
            'name' => $request->validated('name'),
            'email' => $request->validated('email'),
            'job_title' => $request->validated('job_title'),
            'branch_id' => $request->branchId(),
            'permissions' => array_values($request->validated('permissions')),
        ]);

        return back()->with('notice', 'Invitation sent.');
    }

    public function update(SaveEmployeeRequest $request, Shop $shop, ShopEmployee $employee): RedirectResponse
    {
        DB::transaction(function () use ($request, $shop, $employee): void {
            $permissions = array_values($request->validated('permissions'));
            $before = $employee->permissions->map->value->values()->all();

            $employee->user->update(['name' => $request->validated('name')]);
            $employee->forceFill([
                'job_title' => $request->validated('job_title'),
                'branch_id' => $request->branchId(),
                'permissions' => $permissions,
            ])->save();

            $this->audit->record('employee.updated', $request->user(), $shop, $employee, [
                'permissions_before' => $before,
                'permissions_after' => $permissions,
            ]);
        });

        return back()->with('notice', 'Changes saved.');
    }

    public function setActive(Request $request, Shop $shop, ShopEmployee $employee, PlanLimits $limits): RedirectResponse
    {
        Gate::authorize('update', $employee);
        $active = (bool) $request->validate(['active' => ['required', 'boolean']])['active'];

        DB::transaction(function () use ($request, $shop, $employee, $active, $limits): void {
            if ($active && ! $employee->is_active) {
                $limits->ensureRoomForEmployee($shop);
            }

            $employee->forceFill(['is_active' => $active])->save();
            $this->audit->record($active ? 'employee.reactivated' : 'employee.deactivated', $request->user(), $shop, $employee);
        });

        return back()->with('notice', $active ? 'Access restored.' : 'Access removed.');
    }

    public function resendInvitation(Request $request, Shop $shop, ShopEmployee $employee, SendInvitation $invitation): RedirectResponse
    {
        Gate::authorize('update', $employee);
        abort_if($employee->user->email_verified_at !== null || ! $employee->is_active, 409);

        $invitation->handle($employee->user, $shop);
        $this->audit->record('employee.invitation_resent', $request->user(), $shop, $employee);

        return back()->with('notice', 'Invitation sent again.');
    }
}
