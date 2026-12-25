<?php

namespace App\Http\Controllers\Shop;

use App\Models\PrivacySetting;
use Inertia\Inertia;
use Inertia\Response;

class HomeController
{
    public function __invoke(): Response
    {
        $policy = PrivacySetting::current();

        return Inertia::render('Shop/Home', [
            'retention' => [
                'afterPrint' => $policy->after_print_minutes->value,
                'unprinted' => $policy->unprinted_minutes->value,
            ],
        ]);
    }
}
