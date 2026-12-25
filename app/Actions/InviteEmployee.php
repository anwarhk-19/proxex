<?php

namespace App\Actions;

use App\Enums\UserRole;
use App\Enums\UserStatus;
use App\Models\Shop;
use App\Models\ShopEmployee;
use App\Models\User;
use App\Notifications\AccountInvitation;
use App\Support\AuditLogger;
use Illuminate\Auth\Passwords\PasswordBroker;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;

class InviteEmployee
{
    public function __construct(private readonly AuditLogger $audit) {}

    /** @param array{name: string, email: string, job_title: ?string, branch_id: ?int, permissions: list<string>} $data */
    public function handle(User $actor, Shop $shop, array $data): ShopEmployee
    {
        $employee = DB::transaction(function () use ($actor, $shop, $data): ShopEmployee {
            $user = new User(['name' => $data['name'], 'email' => $data['email']]);
            $user->forceFill([
                // Unusable until the invitation is accepted.
                'password' => Str::random(64),
                'role' => UserRole::ShopEmployee,
                'status' => UserStatus::Active,
            ])->save();

            $employee = new ShopEmployee;
            $employee->forceFill([
                'shop_id' => $shop->id,
                'user_id' => $user->id,
                'branch_id' => $data['branch_id'],
                'job_title' => $data['job_title'],
                'permissions' => $data['permissions'],
                'is_active' => true,
            ])->save();

            $this->audit->record('employee.invited', $actor, $shop, $employee, ['permissions' => $data['permissions']]);

            return $employee->setRelation('user', $user);
        });

        $this->send($employee->user, $shop);

        return $employee;
    }

    public function send(User $user, Shop $shop): void
    {
        /** @var PasswordBroker $broker */
        $broker = Password::broker('invitations');

        $user->notify(new AccountInvitation($broker->createToken($user), $shop->name));
    }
}
