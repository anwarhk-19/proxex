<?php

namespace App\Ordering;

use App\Enums\PrintSessionStatus;
use App\Models\PrintSession;
use App\Models\QrCode;
use App\Support\SecureToken;
use App\Tenancy\ShopContext;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Cookie;

/**
 * Temporary access for a customer who scanned a QR code.
 *
 * The token lives only in an encrypted, HttpOnly cookie; the database holds its
 * hash. Each session has its own cookie, so visiting a second shop does not
 * take away control of files left at the first.
 */
class CustomerSessions
{
    private const COOKIE_PREFIX = 'print_';

    public function __construct(private readonly ShopContext $context) {}

    /** @return array{PrintSession, Cookie} */
    public function start(QrCode $code): array
    {
        $token = SecureToken::forCustomerSession();
        $session = new PrintSession;
        $session->forceFill([
            'shop_id' => $code->shop_id,
            'branch_id' => $code->branch_id,
            'qr_code_id' => $code->id,
            'token_hash' => SecureToken::hash($token),
            'status' => PrintSessionStatus::Active,
            'expires_at' => now()->addMinutes((int) config('proxex.session.idle_minutes')),
        ])->save();

        return [$session, $this->cookie($session, $token, (int) config('proxex.session.max_minutes'))];
    }

    /** The visitor's own usable session for this code, so scanning twice returns to the same files. */
    public function resume(Request $request, QrCode $code): ?PrintSession
    {
        foreach ($request->cookies->all() as $name => $token) {
            if (str_starts_with((string) $name, self::COOKIE_PREFIX) && is_string($token)) {
                $session = $this->find(substr((string) $name, strlen(self::COOKIE_PREFIX)), $token);

                if ($session?->qr_code_id === $code->id) {
                    return $session;
                }
            }
        }

        return null;
    }

    /** Whether this browser holds any print session, ended or not. */
    public function hasAny(Request $request): bool
    {
        foreach ($request->cookies->keys() as $name) {
            if (str_starts_with((string) $name, self::COOKIE_PREFIX)) {
                return true;
            }
        }

        return false;
    }

    /** The session named in the URL, if this browser holds its token and it has not ended. */
    public function authenticate(Request $request, string $publicId): ?PrintSession
    {
        $token = $request->cookie(self::COOKIE_PREFIX.$publicId);

        return is_string($token) ? $this->find($publicId, $token) : null;
    }

    /** Keeps the session open while it is in use, up to its fixed maximum. */
    public function touch(PrintSession $session): void
    {
        $idle = now()->addMinutes((int) config('proxex.session.idle_minutes'));
        $limit = ($session->created_at ?? now())->addMinutes((int) config('proxex.session.max_minutes'));

        $session->forceFill(['expires_at' => $idle->min($limit)])->save();
    }

    public function close(PrintSession $session): Cookie
    {
        $session->forceFill(['status' => PrintSessionStatus::Closed, 'ended_at' => now()])->save();

        return $this->cookie($session, '', -1);
    }

    private function find(string $publicId, string $token): ?PrintSession
    {
        // The token is what tells us the shop, so this lookup cannot be limited to one yet.
        $session = $this->context->runPlatformWide(fn () => PrintSession::query()
            ->where('token_hash', SecureToken::hash($token))
            ->first());

        return $session !== null && $session->public_id === $publicId && $session->isUsable() ? $session : null;
    }

    private function cookie(PrintSession $session, string $token, int $minutes): Cookie
    {
        return cookie(
            self::COOKIE_PREFIX.$session->public_id,
            $token,
            $minutes,
            path: '/',
            secure: config('session.secure'),
            httpOnly: true,
            sameSite: 'lax',
        );
    }
}
