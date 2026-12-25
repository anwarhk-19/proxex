<?php

namespace App\Models;

use App\Enums\PrintSessionStatus;
use App\Models\Concerns\HasPublicId;
use App\Support\SecureToken;
use App\Tenancy\BelongsToShop;
use Database\Factories\PrintSessionFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** An anonymous customer's temporary access, created by scanning a shop's QR code. */
class PrintSession extends Model
{
    use BelongsToShop, HasPublicId;

    /** @use HasFactory<PrintSessionFactory> */
    use HasFactory;

    protected $hidden = [
        'token_hash',
    ];

    protected function casts(): array
    {
        return [
            'status' => PrintSessionStatus::class,
            'expires_at' => 'immutable_datetime',
            'ended_at' => 'immutable_datetime',
        ];
    }

    /** @return BelongsTo<QrCode, $this> */
    public function qrCode(): BelongsTo
    {
        return $this->belongsTo(QrCode::class);
    }

    /** @return BelongsTo<ShopBranch, $this> */
    public function branch(): BelongsTo
    {
        return $this->belongsTo(ShopBranch::class, 'branch_id');
    }

    /** @return HasMany<PrintFile, $this> */
    public function files(): HasMany
    {
        return $this->hasMany(PrintFile::class);
    }

    /** @return HasMany<PrintOrder, $this> */
    public function orders(): HasMany
    {
        return $this->hasMany(PrintOrder::class);
    }

    protected static function booted(): void
    {
        static::creating(function (self $session): void {
            $session->reference ??= SecureToken::reference('CS');
        });
    }

    public function isUsable(): bool
    {
        return $this->status === PrintSessionStatus::Active && $this->expires_at->isFuture();
    }
}
