<?php

namespace App\Actions;

use App\Models\User;
use App\Support\AuditLogger;
use Illuminate\Auth\Passwords\PasswordBroker;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password as PasswordRule;
use Illuminate\Validation\ValidationException;

/** Sets a password using a single-use emailed link: a password reset or an invitation. */
class SetPasswordFromLink
{
    public function __construct(private readonly AuditLogger $audit) {}

    public function handle(Request $request, string $broker, string $auditAction): void
    {
        $request->validate([
            'token' => ['required', 'string'],
            'email' => ['required', 'string', 'email'],
            'password' => ['required', 'string', 'confirmed', PasswordRule::defaults()],
        ]);

        $status = Password::broker($broker)->reset(
            $request->only('email', 'password', 'password_confirmation', 'token'),
            function (User $user, string $password) use ($auditAction): void {
                $user->forceFill([
                    'password' => $password,
                    // Signs out "remember me" devices too.
                    'remember_token' => Str::random(60),
                    // Opening the link proves the address works.
                    'email_verified_at' => $user->email_verified_at ?? now(),
                ])->save();

                // Any other link still sitting in the mailbox stops working.
                foreach (['users', 'invitations'] as $name) {
                    /** @var PasswordBroker $links */
                    $links = Password::broker($name);
                    $links->deleteToken($user);
                }

                $this->audit->record($auditAction, $user, subject: $user);
            },
        );

        if ($status !== Password::PASSWORD_RESET) {
            // One message for a wrong token and an unknown address alike.
            throw ValidationException::withMessages(['email' => __('passwords.token')]);
        }
    }
}
