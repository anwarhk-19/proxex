<?php

namespace App\Http\Controllers\Auth;

use App\Actions\SetPasswordFromLink;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class InvitationController
{
    public function show(Request $request, string $token): Response
    {
        return Inertia::render('Auth/SetPassword', [
            'token' => $token,
            'email' => $request->string('email')->toString(),
            'invitation' => true,
        ]);
    }

    public function accept(Request $request, SetPasswordFromLink $setPassword): RedirectResponse
    {
        $setPassword->handle($request, 'invitations', 'auth.invitation_accepted');

        return redirect()->route('login')->with('notice', 'Your account is ready. Sign in to continue.');
    }
}
