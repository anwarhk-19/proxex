<?php

namespace App\Http\Controllers\Shop;

use App\Enums\AfterPrintRetention;
use App\Enums\UnprintedExpiry;
use App\Http\Controllers\Controller;
use App\Models\PrivacySetting;
use App\Support\AuditLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Inertia\Inertia;
use Inertia\Response;

class SettingsController extends Controller
{
    public function __construct(private readonly AuditLogger $audit) {}

    public function edit(Request $request): Response
    {
        $policy = PrivacySetting::current();

        return Inertia::render('Shop/Settings', [
            'details' => $this->shop($request)->only(['name', 'phone', 'address', 'accepts_files']),
            'deletion' => $policy->only(['after_print_minutes', 'unprinted_minutes']),
            'options' => [
                'after_print_minutes' => array_column(AfterPrintRetention::cases(), 'value'),
                'unprinted_minutes' => array_column(UnprintedExpiry::cases(), 'value'),
            ],
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $this->shop($request)->update($request->validate([
            'name' => ['required', 'string', 'max:255'],
            'phone' => ['nullable', 'string', 'max:20', 'regex:/^[0-9+() -]+$/'],
            'address' => ['nullable', 'string', 'max:255'],
            'accepts_files' => ['required', 'boolean'],
        ]));

        return back()->with('notice', 'Changes saved.');
    }

    /** Only the two durations. The other privacy rules are constants and cannot be sent here. */
    public function updateDeletion(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'after_print_minutes' => ['required', 'integer', Rule::enum(AfterPrintRetention::class)],
            'unprinted_minutes' => ['required', 'integer', Rule::enum(UnprintedExpiry::class)],
        ]);

        DB::transaction(function () use ($request, $data): void {
            $policy = PrivacySetting::query()->lockForUpdate()->findOrFail(1);
            $before = $policy->only(array_keys($data));
            $policy->forceFill(array_map(intval(...), $data));

            if ($policy->isDirty()) {
                $policy->save();
                $this->audit->record('privacy.retention_changed', $this->user($request), details: [
                    'from' => $before,
                    'to' => $policy->only(array_keys($data)),
                ]);
            }
        });

        return back()->with('notice', 'Deletion times saved.');
    }

    public function updatePassword(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'current_password' => ['required', 'string', 'current_password:web'],
            'password' => ['required', 'string', 'confirmed', 'different:current_password', Password::defaults()],
        ]);

        // Every other session ends on its next request: AuthenticateSession compares password hashes.
        $user = $this->user($request);
        $user->forceFill(['password' => $data['password'], 'remember_token' => Str::random(60)])->save();
        $request->session()->regenerate();
        $this->audit->record('auth.password_changed', $user, subject: $user);

        return back()->with('notice', 'Your password has been changed. Other devices are signed out.');
    }
}
