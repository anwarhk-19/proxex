<?php

namespace App\Actions;

use App\Models\Shop;
use App\Models\User;
use App\Notifications\AccountInvitation;
use Illuminate\Auth\Passwords\PasswordBroker;
use Illuminate\Support\Facades\Password;

class SendInvitation
{
    public function handle(User $user, Shop $shop): void
    {
        /** @var PasswordBroker $broker */
        $broker = Password::broker('invitations');

        $user->notify(new AccountInvitation($broker->createToken($user), $shop->name));
    }
}
