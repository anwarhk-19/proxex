<?php

namespace App\Ordering;

use App\Enums\PrintFileStatus;
use App\Enums\PrintOrderStatus;
use App\Models\PrintOrder;
use Illuminate\Database\Eloquent\Builder;

/**
 * The lists on a shop's Orders page. Every sent order is in exactly one of
 * New, Pending, Printing, Completed and Cancelled. Open joins the first three.
 */
enum OrderList: string
{
    case Open = 'open';
    case New = 'new';
    case Pending = 'pending';
    case Printing = 'printing';
    case Completed = 'completed';
    case Cancelled = 'cancelled';

    public function label(): string
    {
        return match ($this) {
            self::Open => 'All open',
            default => $this->name,
        };
    }

    /** Work is done oldest first. History is read newest first. */
    public function isHistory(): bool
    {
        return $this === self::Completed || $this === self::Cancelled;
    }

    /**
     * @param  Builder<PrintOrder>  $query
     * @return Builder<PrintOrder>
     */
    public function apply(Builder $query): Builder
    {
        return $query->where(fn (Builder $query) => match ($this) {
            self::Open => $query->whereIn('status', [PrintOrderStatus::Pending, PrintOrderStatus::Accepted, PrintOrderStatus::Printing])
                ->orWhere(fn (Builder $query) => $this->failed($query, canRetry: true)),
            self::New => $query->where('status', PrintOrderStatus::Pending),
            self::Pending => $query->where('status', PrintOrderStatus::Accepted)
                ->orWhere(fn (Builder $query) => $this->failed($query, canRetry: true)),
            self::Printing => $query->where('status', PrintOrderStatus::Printing),
            self::Completed => $query->where('status', PrintOrderStatus::Completed),
            self::Cancelled => $query->whereIn('status', [PrintOrderStatus::Cancelled, PrintOrderStatus::Expired, PrintOrderStatus::Deleted])
                ->orWhere(fn (Builder $query) => $this->failed($query, canRetry: false)),
        });
    }

    /**
     * A failed print is still work while its files exist. After that it is over.
     *
     * @param  Builder<PrintOrder>  $query
     */
    private function failed(Builder $query, bool $canRetry): void
    {
        $query->where('status', PrintOrderStatus::Failed)->whereHas(
            'files',
            fn (Builder $files) => $files->where('status', PrintFileStatus::Stored)->where('expires_at', '>', now()),
            $canRetry ? '>=' : '<',
            1,
        );
    }
}
