<?php

namespace App\Models;

use App\Enums\QrCodeStatus;
use App\Models\Concerns\HasPublicId;
use Database\Factories\ShopFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;

/** The print shop. Whose it is cannot be mass assigned. */
class Shop extends Model
{
    /** @use HasFactory<ShopFactory> */
    use HasFactory;

    use HasPublicId, SoftDeletes;

    protected $fillable = [
        'name',
        'phone',
        'address',
        'accepts_files',
    ];

    protected function casts(): array
    {
        return ['accepts_files' => 'boolean'];
    }

    /** @return BelongsTo<User, $this> */
    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_id');
    }

    /** @return HasOne<QrCode, $this> the working one. The database allows only one. */
    public function qrCode(): HasOne
    {
        return $this->hasOne(QrCode::class)->where('status', QrCodeStatus::Active);
    }

    public function isOwnedBy(User $user): bool
    {
        return $this->owner_id === $user->id;
    }
}
