<?php

namespace App\Models;

use App\Enums\DocumentFormat;
use App\Enums\PrintFileStatus;
use App\Models\Concerns\HasPublicId;
use App\Tenancy\BelongsToShop;
use Database\Factories\PrintFileFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Temporary metadata of an uploaded document; contents are on the documents disk.
 * `expires_at` is the single deadline the deletion engine acts on.
 */
class PrintFile extends Model
{
    use BelongsToShop, HasPublicId;

    /** @use HasFactory<PrintFileFactory> */
    use HasFactory;

    protected $hidden = [
        'storage_key',
        'encryption_key',
    ];

    protected function casts(): array
    {
        return [
            'original_name' => 'encrypted',
            'encryption_key' => 'encrypted',
            'format' => DocumentFormat::class,
            'status' => PrintFileStatus::class,
            'size_bytes' => 'integer',
            'page_count' => 'integer',
            'expires_at' => 'immutable_datetime',
            'access_revoked_at' => 'immutable_datetime',
            'purged_at' => 'immutable_datetime',
        ];
    }

    /** @return BelongsTo<PrintSession, $this> */
    public function session(): BelongsTo
    {
        return $this->belongsTo(PrintSession::class, 'print_session_id');
    }

    /** @return BelongsTo<PrintOrder, $this> */
    public function order(): BelongsTo
    {
        return $this->belongsTo(PrintOrder::class, 'print_order_id');
    }

    /** Past its deadline, or a deletion that started and did not finish. */
    public function isDueForDeletion(): bool
    {
        return $this->status !== PrintFileStatus::Deleted
            && ($this->status !== PrintFileStatus::Stored || ! $this->expires_at->isFuture());
    }

    /** Every read of the contents must pass this, whether or not a job has run yet. */
    public function isAccessible(): bool
    {
        return $this->status === PrintFileStatus::Stored
            && $this->access_revoked_at === null
            && $this->expires_at->isFuture();
    }
}
