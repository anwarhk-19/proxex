<?php

namespace App\Models;

use App\Enums\PrintJobStatus;
use App\Models\Concerns\HasPublicId;
use App\Tenancy\BelongsToShop;
use Database\Factories\PrintJobFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One printing attempt, with the result the operator confirmed. */
class PrintJob extends Model
{
    use BelongsToShop, HasPublicId;

    /** @use HasFactory<PrintJobFactory> */
    use HasFactory;

    protected function casts(): array
    {
        return [
            'status' => PrintJobStatus::class,
            'started_at' => 'immutable_datetime',
            'confirmed_at' => 'immutable_datetime',
        ];
    }

    /** @return BelongsTo<PrintOrder, $this> */
    public function order(): BelongsTo
    {
        return $this->belongsTo(PrintOrder::class, 'print_order_id');
    }

    /** @return BelongsTo<Printer, $this> */
    public function printer(): BelongsTo
    {
        return $this->belongsTo(Printer::class);
    }

    /** @return BelongsTo<User, $this> */
    public function operator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'operator_id');
    }
}
