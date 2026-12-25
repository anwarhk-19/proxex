<?php

namespace App\Models;

use App\Enums\PrintFileStatus;
use App\Enums\PrintOrderStatus;
use App\Models\Concerns\HasPublicId;
use App\Support\SecureToken;
use App\Tenancy\BelongsToShop;
use Database\Factories\PrintOrderFactory;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Permanent business record. Never add file names or customer details to it. */
class PrintOrder extends Model
{
    use BelongsToShop, HasPublicId;

    /** @use HasFactory<PrintOrderFactory> */
    use HasFactory;

    protected function casts(): array
    {
        return [
            'status' => PrintOrderStatus::class,
            'submitted_at' => 'immutable_datetime',
            'completed_at' => 'immutable_datetime',
            'cancelled_at' => 'immutable_datetime',
        ];
    }

    /** @return BelongsTo<PrintSession, $this> */
    public function session(): BelongsTo
    {
        return $this->belongsTo(PrintSession::class, 'print_session_id');
    }

    /** @return HasMany<PrintOrderItem, $this> */
    public function items(): HasMany
    {
        return $this->hasMany(PrintOrderItem::class);
    }

    /** @return HasMany<PrintFile, $this> */
    public function files(): HasMany
    {
        return $this->hasMany(PrintFile::class);
    }

    /**
     * Still work for the shop: not finished, and with a file that can be opened. The rest is history.
     *
     * @param  Builder<$this>  $query
     */
    #[Scope]
    protected function waiting(Builder $query): void
    {
        $query->whereIn('status', [PrintOrderStatus::Pending, PrintOrderStatus::Printing])->whereHas(
            'files',
            fn (Builder $files) => $files->where('status', PrintFileStatus::Stored)->where('expires_at', '>', now()),
        );
    }

    protected static function booted(): void
    {
        static::creating(function (self $order): void {
            $order->reference ??= SecureToken::reference('PX');
        });

    }
}
