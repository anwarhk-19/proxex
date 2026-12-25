<?php

namespace App\Support;

use App\Models\PrintSession;
use App\Models\Shop;
use App\Models\ShopBranch;
use Illuminate\Http\Request;

/** How a page connects to Reverb. Without it, pages refresh on a timer. */
class LiveConnection
{
    public static function shopChannel(Shop $shop, ?ShopBranch $branch = null): string
    {
        return "shop.{$shop->public_id}".($branch === null ? '' : ".branch.{$branch->public_id}");
    }

    public static function sessionChannel(PrintSession $session): string
    {
        return "session.{$session->public_id}";
    }

    /** @return array<string, mixed>|null null when live updates are switched off */
    public static function describe(Request $request, string $channel, string $authUrl): ?array
    {
        if (! self::isEnabled()) {
            return null;
        }

        return [
            'key' => config('broadcasting.connections.reverb.key'),
            'host' => self::host($request),
            'port' => self::port($request),
            'secure' => $request->isSecure(),
            'channel' => $channel,
            'authUrl' => $authUrl,
        ];
    }

    /** For the content security policy. */
    public static function origin(Request $request): ?string
    {
        return self::isEnabled()
            ? ($request->isSecure() ? 'wss' : 'ws').'://'.self::host($request).':'.self::port($request)
            : null;
    }

    private static function isEnabled(): bool
    {
        return config('broadcasting.default') === 'reverb' && filled(config('broadcasting.connections.reverb.key'));
    }

    private static function host(Request $request): string
    {
        return config('proxex.live.host') ?: $request->getHost();
    }

    private static function port(Request $request): int
    {
        return (int) (config('proxex.live.port') ?: $request->getPort());
    }
}
