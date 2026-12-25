<?php

namespace App\Actions;

use App\Models\User;
use App\Support\AuditLogger;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password as PasswordRule;
use Illuminate\Validation\ValidationException;

/** Sets a password using a single-use emailed link. */
class SetPasswordFromLink
{
    public function __construct(private readonly AuditLogger $audit) {}

    public function handle(Request $request): void
    {
        $request->validate([
            'token' => ['required', 'string'],
            'email' => ['required', 'string', 'email'],
            'password' => ['required', 'string', 'confirmed', PasswordRule::defaults()],
        ]);

        $status = Password::reset(
            $request->only('email', 'password', 'password_confirmation', 'token'),
            function (User $user, string $password): void {
                $user->forceFill([
                    'password' => $password,
                    // Signs out "remember me" devices too.
                    'remember_token' => Str::random(60),
                    // Opening the link proves the address works.
                    'email_verified_at' => $user->email_verified_at ?? now(),
                ])->save();

                $this->audit->record('auth.password_reset', $user, subject: $user);
            },
        );

        if ($status !== Password::PASSWORD_RESET) {
            // One message for a wrong token and an unknown address alike.
            throw ValidationException::withMessages(['email' => __('passwords.token')]);
        }
    }
}
