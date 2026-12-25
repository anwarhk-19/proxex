<?php

namespace App\Http\Middleware;

use App\Documents\DeletionMonitor;
use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Http\Request;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    protected $rootView = 'app';

    /** @return array<string, mixed> */
    public function share(Request $request): array
    {
        return [
            ...parent::share($request),
            'appName' => config('app.name'),
            'user' => function () use ($request): ?array {
                $user = $request->hasSession() ? $request->user() : null;

                return $user instanceof User
                    ? ['name' => $user->name, 'email' => $user->email, 'role' => $user->role->value]
                    : null;
            },
            // Files that should be gone and are not. Only the Master Admin sees it.
            'deletionProblems' => fn (): ?int => $request->hasSession() && $request->user()?->role === UserRole::MasterAdmin
                ? app(DeletionMonitor::class)->troubledCount() : null,
            'notice' => fn () => $request->hasSession() ? $request->session()->get('notice') : null,
        ];
    }
}
