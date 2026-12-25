<?php

namespace App\Http\Controllers\Admin;

use App\Enums\AfterPrintRetention;
use App\Enums\UnprintedExpiry;
use App\Models\PrivacySetting;
use App\Models\User;
use App\Support\AuditLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** The retention policy of the whole platform. Its fixed rules are constants and cannot be sent here. */
class PrivacyController
{
    public function edit(): Response
    {
        $policy = PrivacySetting::current()->load('updatedBy');

        return Inertia::render('Admin/Privacy', [
            'afterPrint' => $policy->after_print_minutes->value,
            'unprinted' => $policy->unprinted_minutes->value,
            'afterPrintOptions' => array_column(AfterPrintRetention::cases(), 'value'),
            'unprintedOptions' => array_column(UnprintedExpiry::cases(), 'value'),
            'changed' => $policy->updatedBy === null ? null : ['by' => $policy->updatedBy->name, 'at' => $policy->updated_at?->toIso8601String()],
        ]);
    }

    public function update(Request $request, AuditLogger $audit): RedirectResponse
    {
        $data = $request->validate([
            'after_print_minutes' => ['required', 'integer', Rule::enum(AfterPrintRetention::class)],
            'unprinted_minutes' => ['required', 'integer', Rule::enum(UnprintedExpiry::class)],
        ]);
        /** @var User $user */
        $user = $request->user();

        DB::transaction(function () use ($data, $user, $audit): void {
            $policy = PrivacySetting::query()->lockForUpdate()->findOrFail(1);
            $before = $policy->only(['after_print_minutes', 'unprinted_minutes']);
            $policy->forceFill(array_map(intval(...), $data));

            if (! $policy->isDirty()) {
                return;
            }

            $policy->forceFill(['updated_by' => $user->id])->save();
            $audit->record('privacy.retention_changed', $user, details: [
                'from' => $before,
                'to' => $policy->only(['after_print_minutes', 'unprinted_minutes']),
            ]);
        });

        return back()->with('notice', 'Retention settings saved.');
    }
}
