<?php

namespace App\Http\Controllers;

use App\Ads\AdCounter;
use App\Enums\AdKind;
use App\Models\Ad;
use App\Models\PlatformSetting;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Response;

/** What a visitor's browser needs to show an ad. Counts are totals: no visitor is recorded. */
class AdController
{
    public function __construct(private readonly AdCounter $counter) {}

    public function view(string $ad): Response
    {
        $this->counter->view($this->running($ad));

        return response()->noContent();
    }

    /** The address comes from our own record, so this cannot be used to send people elsewhere. */
    public function open(string $ad): RedirectResponse
    {
        $ad = $this->running($ad);
        abort_if($ad->kind !== AdKind::Banner, 404);
        $this->counter->click($ad);

        return redirect()->away((string) $ad->link_url);
    }

    /**
     * A network's code, sealed off from the site. The sandbox gives it an origin of its
     * own, so it cannot read the page around it, our cookies or any document, and it
     * cannot move the visitor to another page. It stays sealed when opened directly.
     */
    public function frame(string $ad): Response
    {
        $ad = $this->running($ad);
        abort_if($ad->kind !== AdKind::Network, 404);

        return response('<!DOCTYPE html><meta charset="utf-8"><style>body{margin:0;overflow:hidden}</style><body>'.$ad->code)
            ->header('Content-Security-Policy', implode('; ', [
                'sandbox allow-scripts allow-popups allow-popups-to-escape-sandbox',
                "default-src https: data: blob: 'unsafe-inline' 'unsafe-eval'",
                "media-src 'none'",
                "object-src 'none'",
                "form-action 'none'",
                "frame-ancestors 'self'",
            ]))
            ->header('X-Frame-Options', 'SAMEORIGIN')
            // Networks check which site an ad is on. This tells them the site, never the page.
            ->header('Referrer-Policy', 'origin')
            ->header('X-Robots-Tag', 'noindex');
    }

    /** Lists who may sell ads here. Networks read it at this fixed address. */
    public function sellers(): Response
    {
        $settings = PlatformSetting::current();
        $lines = array_filter([
            $settings->google_publisher === null ? null : 'google.com, '.str_replace('ca-', '', $settings->google_publisher).', DIRECT, f08c47fec0942fa0',
            $settings->ads_txt,
        ]);

        return response(implode("\n", $lines)."\n")->header('Content-Type', 'text/plain; charset=utf-8');
    }

    private function running(string $id): Ad
    {
        return Ad::query()->running()->where('public_id', $id)->firstOrFail();
    }
}
