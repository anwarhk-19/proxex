<?php

namespace App\Support;

use App\Models\AuditLog;
use App\Models\Shop;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

/**
 * Records security-relevant actions.
 *
 * `details` must never contain document contents, file names, storage paths,
 * tokens or customer data. Known offenders are rejected as a safety net.
 */
class AuditLogger
{
    private const FORBIDDEN_KEYS = [
        'password', 'token', 'token_hash', 'original_name', 'file_name',
        'storage_key', 'encryption_key', 'path', 'contents', 'url',
    ];

    /** @param array<string, mixed> $details */
    public function record(
        string $action,
        ?User $actor = null,
        ?Shop $shop = null,
        ?Model $subject = null,
        array $details = [],
        bool $keepAddress = false,
    ): AuditLog {
        $this->rejectPrivateDetails($details);

        // An anonymous customer's address is personal data, so only staff addresses are kept.
        // $keepAddress is for staff pages used before anyone is signed in, such as a failed login.
        $request = $actor === null && ! $keepAddress ? null : request();

        $log = new AuditLog;
        $log->forceFill([
            'shop_id' => $shop?->id,
            'actor_id' => $actor?->id,
            'actor_role' => $actor === null ? 'system' : $actor->role->value,
            'action' => $action,
            'subject_type' => $subject === null ? null : class_basename($subject),
            'subject_public_id' => $subject?->getAttribute('public_id'),
            'details' => $details === [] ? null : $details,
            'ip_address' => $request?->ip(),
            'user_agent' => $request === null ? null : Str::limit((string) $request->userAgent(), 250, ''),
        ])->save();

        return $log;
    }

    /** @param array<array-key, mixed> $details */
    private function rejectPrivateDetails(array $details): void
    {
        foreach ($details as $key => $value) {
            if (in_array($key, self::FORBIDDEN_KEYS, true)) {
                throw new \InvalidArgumentException("Audit details must not contain [{$key}].");
            }

            if (is_array($value)) {
                $this->rejectPrivateDetails($value);
            }
        }
    }
}
