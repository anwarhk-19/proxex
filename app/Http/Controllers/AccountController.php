<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Support\AuditLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;
use Inertia\Inertia;
use Inertia\Response;

class AccountController
{
    public function edit(): Response
    {
        return Inertia::render('Account');
    }

    public function update(Request $request): RedirectResponse
    {
        $data = $request->validate(['name' => ['required', 'string', 'max:255']]);
        $this->user($request)->update($data);

        return back()->with('notice', 'Your name has been saved.');
    }

    public function updatePassword(Request $request, AuditLogger $audit): RedirectResponse
    {
        $data = $request->validate([
            'current_password' => ['required', 'string', 'current_password:web'],
            'password' => ['required', 'string', 'confirmed', 'different:current_password', Password::defaults()],
        ]);

        // Every other session ends on its next request: AuthenticateSession compares password hashes.
        $user = $this->user($request);
        $user->forceFill(['password' => $data['password'], 'remember_token' => Str::random(60)])->save();
        $request->session()->regenerate();
        $audit->record('auth.password_changed', $user, subject: $user);

        return back()->with('notice', 'Your password has been changed. Other devices are signed out.');
    }

    private function user(Request $request): User
    {
        /** @var User */
        return $request->user();
    }
}
