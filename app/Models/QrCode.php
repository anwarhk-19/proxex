<?php

namespace App\Models;

use App\Enums\QrCodeStatus;
use App\Models\Concerns\HasPublicId;
use App\Support\SecureToken;
use App\Tenancy\BelongsToShop;
use Database\Factories\QrCodeFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/** The token is permanent until revoked. Regenerating revokes this row and adds a new one. */
class QrCode extends Model
{
    use BelongsToShop, HasPublicId;

    /** @use HasFactory<QrCodeFactory> */
    use HasFactory;

    protected function casts(): array
    {
        return [
            'status' => QrCodeStatus::class,
            'revoked_at' => 'immutable_datetime',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (self $code): void {
            $code->token ??= SecureToken::forQrCode();
        });
    }
}
