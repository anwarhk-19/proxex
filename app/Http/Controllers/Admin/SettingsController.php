<?php

namespace App\Http\Controllers\Admin;

use App\Models\PlatformSetting;
use App\Support\AuditLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class SettingsController
{
    /** Amounts are stored in hundredths, so currencies without two decimals are not offered. */
    private const CURRENCIES = ['INR', 'USD', 'EUR', 'GBP', 'AED', 'AUD', 'CAD', 'SGD', 'LKR', 'NPR', 'BDT', 'PKR'];

    private const FIELDS = ['support_email', 'support_phone', 'timezone', 'currency', 'orders_paused', 'subscription_required', 'trial_days', 'grace_days'];

    public function edit(): Response
    {
        return Inertia::render('Admin/Settings', [
            'settings' => PlatformSetting::current()->only(self::FIELDS),
            'timezones' => timezone_identifiers_list(),
            'currencies' => self::CURRENCIES,
        ]);
    }

    public function update(Request $request, AuditLogger $audit): RedirectResponse
    {
        $data = $request->validate([
            'support_email' => ['nullable', 'string', 'email', 'max:255'],
            'support_phone' => ['nullable', 'string', 'max:20', 'regex:/^[0-9+() .-]+$/'],
            'timezone' => ['required', 'string', Rule::in(timezone_identifiers_list())],
            'currency' => ['required', 'string', Rule::in(self::CURRENCIES)],
            'orders_paused' => ['required', 'boolean'],
            'subscription_required' => ['required', 'boolean'],
            'trial_days' => ['required', 'integer', 'between:0,90'],
            'grace_days' => ['required', 'integer', 'between:0,60'],
        ], ['support_phone.regex' => 'Use only digits, spaces and + ( ) - . in the phone number.']);

        DB::transaction(function () use ($request, $data, $audit): void {
            $settings = PlatformSetting::query()->lockForUpdate()->findOrFail(1);
            $settings->forceFill($data);
            $changed = array_keys($settings->getDirty());

            if ($changed !== []) {
                $settings->save();
                $audit->record('platform.settings_changed', $request->user(), details: ['to' => $settings->only($changed)]);
            }
        });

        return back()->with('notice', 'Settings saved.');
    }
}
