<?php

namespace App\Http\Controllers\Auth;

use App\Actions\SetPasswordFromLink;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Password;
use Inertia\Inertia;
use Inertia\Response;

class PasswordResetController
{
    public function request(): Response
    {
        return Inertia::render('Auth/ForgotPassword');
    }

    public function send(Request $request): RedirectResponse
    {
        $request->validate(['email' => ['required', 'string', 'email', 'max:255']]);

        Password::broker('users')->sendResetLink($request->only('email'));

        // The same answer every time, so this form cannot be used to find accounts.
        return back()->with('notice', 'If that address has an account, a reset link is on its way.');
    }

    public function edit(Request $request, string $token): Response
    {
        return Inertia::render('Auth/SetPassword', [
            'token' => $token,
            'email' => $request->string('email')->toString(),
            'invitation' => false,
        ]);
    }

    public function update(Request $request, SetPasswordFromLink $setPassword): RedirectResponse
    {
        $setPassword->handle($request, 'users', 'auth.password_reset');

        return redirect()->route('login')->with('notice', 'Your password has been changed. Sign in to continue.');
    }
}
