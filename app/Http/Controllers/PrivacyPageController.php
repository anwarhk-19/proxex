<?php

namespace App\Http\Controllers;

use App\Enums\AdKind;
use App\Models\Ad;
use App\Models\PlatformSetting;
use App\Models\PrivacySetting;
use Inertia\Inertia;
use Inertia\Response;

/** Describes what the platform does right now, from the settings in force. */
class PrivacyPageController
{
    public function __invoke(): Response
    {
        $policy = PrivacySetting::current();
        $settings = PlatformSetting::current();

        return Inertia::render('Privacy', [
            'retention' => ['afterPrint' => $policy->after_print_minutes->value, 'unprinted' => $policy->unprinted_minutes->value],
            'usesNetworks' => Ad::query()->running()->where('kind', AdKind::Network)->exists(),
            'usesGoogle' => $settings->google_publisher !== null && $settings->google_slot !== null,
            'contact' => $settings->support_email,
        ]);
    }
}
