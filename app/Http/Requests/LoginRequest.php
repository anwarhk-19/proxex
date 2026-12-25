<?php

namespace App\Http\Requests;

use App\Enums\UserStatus;
use App\Models\User;
use App\Support\AuditLogger;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class LoginRequest extends FormRequest
{
    private const ATTEMPTS_PER_ACCOUNT = 5;

    private const ATTEMPTS_PER_ADDRESS = 30;

    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return [
            'email' => ['required', 'string', 'email', 'max:255'],
            'password' => ['required', 'string', 'max:255'],
            'remember' => ['boolean'],
        ];
    }

    public function authenticate(AuditLogger $audit): User
    {
        $this->ensureNotRateLimited();

        $suspended = false;
        // Laravel only runs this callback once the password is known to be right,
        // so "suspended" is never revealed to someone guessing.
        $signedIn = Auth::attemptWhen(
            $this->only('email', 'password'),
            function (User $user) use (&$suspended): bool {
                $suspended = $user->status !== UserStatus::Active;

                return ! $suspended;
            },
            $this->boolean('remember'),
        );

        if (! $signedIn) {
            foreach ($this->limits() as $key => $max) {
                RateLimiter::hit($key, 60);
            }

            $audit->record(
                'auth.login_failed',
                subject: User::query()->where('email', $this->string('email'))->first(),
                details: ['reason' => $suspended ? 'suspended' : 'credentials'],
                keepAddress: true,
            );

            throw ValidationException::withMessages(['email' => __($suspended ? 'auth.suspended' : 'auth.failed')]);
        }

        RateLimiter::clear(array_key_first($this->limits()));

        /** @var User */
        return Auth::user();
    }

    private function ensureNotRateLimited(): void
    {
        foreach ($this->limits() as $key => $max) {
            if (RateLimiter::tooManyAttempts($key, $max)) {
                throw ValidationException::withMessages([
                    'email' => __('auth.throttle', ['seconds' => RateLimiter::availableIn($key)]),
                ])->status(429);
            }
        }
    }

    /** @return non-empty-array<string, int> */
    private function limits(): array
    {
        $account = hash('sha256', Str::lower($this->string('email')->toString()).'|'.$this->ip());

        return [
            "login:account:{$account}" => self::ATTEMPTS_PER_ACCOUNT,
            "login:address:{$this->ip()}" => self::ATTEMPTS_PER_ADDRESS,
        ];
    }
}
