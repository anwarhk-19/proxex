<?php

namespace App\Models;

use App\Enums\QrCodeStatus;
use App\Models\Concerns\HasPublicId;
use App\Support\SecureToken;
use App\Tenancy\BelongsToShop;
use Database\Factories\QrCodeFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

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
            'last_scanned_at' => 'immutable_datetime',
        ];
    }

    /** @return BelongsTo<ShopBranch, $this> */
    public function branch(): BelongsTo
    {
        return $this->belongsTo(ShopBranch::class, 'branch_id');
    }

    protected static function booted(): void
    {
        static::creating(function (self $code): void {
            $code->token ??= SecureToken::forQrCode();
        });
    }
}
