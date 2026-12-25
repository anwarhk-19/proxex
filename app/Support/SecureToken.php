<?php

namespace App\Support;

/** Random identifiers. All of them come from the operating system's CSPRNG. */
final class SecureToken
{
    /** No 0/O, 1/I/L or U, so references survive being read aloud. */
    private const REFERENCE_ALPHABET = '23456789ABCDEFGHJKMNPQRSTVWXYZ';

    /** 128 bits. Printed on posters, so it is kept short to keep the QR code easy to scan. */
    public static function forQrCode(): string
    {
        return self::urlSafe(16);
    }

    /** 256 bits. This is the customer's only credential, so only its hash is stored. */
    public static function forCustomerSession(): string
    {
        return self::urlSafe(32);
    }

    public static function hash(string $token): string
    {
        return hash('sha256', $token);
    }

    /** Human-readable label such as PX-7KQ2M9XD. It identifies; it never authorizes. */
    public static function reference(string $prefix, int $length = 8): string
    {
        $last = strlen(self::REFERENCE_ALPHABET) - 1;
        $code = '';

        for ($i = 0; $i < $length; $i++) {
            $code .= self::REFERENCE_ALPHABET[random_int(0, $last)];
        }

        return "{$prefix}-{$code}";
    }

    /** @param int<1, max> $bytes */
    private static function urlSafe(int $bytes): string
    {
        return rtrim(strtr(base64_encode(random_bytes($bytes)), '+/', '-_'), '=');
    }
}
