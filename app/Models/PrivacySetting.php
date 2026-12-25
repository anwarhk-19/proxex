<?php

namespace App\Models;

use App\Enums\AfterPrintRetention;
use App\Enums\UnprintedExpiry;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

/**
 * The platform-wide retention policy: exactly one row, read by every shop.
 *
 * Only the two durations can vary. The rules below are constants so that no
 * request, setting or database edit can switch them.
 */
class PrivacySetting extends Model
{
    protected function casts(): array
    {
        return [
            'after_print_minutes' => AfterPrintRetention::class,
            'unprinted_minutes' => UnprintedExpiry::class,
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function updatedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    public const CUSTOMER_CAN_DELETE = true;

    public const SHOP_CAN_DOWNLOAD = false;

    public const SHOP_CAN_DELETE = false;

    public $incrementing = false;

    protected static function booted(): void
    {
        static::creating(fn () => throw new LogicException('The privacy policy is created by its migration.'));
        static::deleting(fn () => throw new LogicException('The privacy policy cannot be deleted.'));
    }

    public static function current(): self
    {
        return self::query()->findOrFail(1);
    }

    public function unprintedDeadline(CarbonImmutable $uploadedAt): CarbonImmutable
    {
        return $uploadedAt->addMinutes($this->unprinted_minutes->value);
    }

    public function printedDeadline(CarbonImmutable $confirmedAt): CarbonImmutable
    {
        return $confirmedAt->addMinutes($this->after_print_minutes->value);
    }
}
