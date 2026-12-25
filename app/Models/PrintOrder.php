<?php

namespace App\Models;

use App\Enums\PrintOrderStatus;
use App\Events\OrderChanged;
use App\Models\Concerns\HasPublicId;
use App\Support\SecureToken;
use App\Tenancy\BelongsToShop;
use Database\Factories\PrintOrderFactory;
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
            'accepted_at' => 'immutable_datetime',
            'completed_at' => 'immutable_datetime',
            'cancelled_at' => 'immutable_datetime',
            'subtotal_minor' => 'integer',
            'service_fee_minor' => 'integer',
            'tax_minor' => 'integer',
            'total_minor' => 'integer',
        ];
    }

    /** @return BelongsTo<PrintSession, $this> */
    public function session(): BelongsTo
    {
        return $this->belongsTo(PrintSession::class, 'print_session_id');
    }

    /** @return BelongsTo<ShopBranch, $this> */
    public function branch(): BelongsTo
    {
        return $this->belongsTo(ShopBranch::class, 'branch_id');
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

    /** @return HasMany<PrintJob, $this> */
    public function jobs(): HasMany
    {
        return $this->hasMany(PrintJob::class);
    }

    /** @return HasMany<Payment, $this> */
    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class);
    }

    protected static function booted(): void
    {
        static::creating(function (self $order): void {
            $order->reference ??= SecureToken::reference('PX');
        });

        // Here and not in each action, so no change can be forgotten.
        static::updated(function (self $order): void {
            if ($order->wasChanged(['status', 'total_minor'])) {
                OrderChanged::announce($order, isNew: $order->wasChanged('submitted_at'));
            }
        });
    }
}
