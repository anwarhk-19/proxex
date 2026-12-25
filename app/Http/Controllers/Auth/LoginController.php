<?php

namespace App\Http\Controllers\Auth;

use App\Http\Requests\LoginRequest;
use App\Models\User;
use App\Support\AuditLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Inertia\Inertia;
use Inertia\Response;

class LoginController
{
    public function create(): Response
    {
        return Inertia::render('Auth/Login');
    }

    public function store(LoginRequest $request, AuditLogger $audit): RedirectResponse
    {
        $user = $request->authenticate($audit);
        $request->session()->regenerate();

        $user->forceFill(['last_login_at' => now()])->save();
        $audit->record('auth.login', $user);

        return redirect()->intended(route('shop.orders.index'));
    }

    public function destroy(Request $request, AuditLogger $audit): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $audit->record('auth.logout', $user);

        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login');
    }
}
