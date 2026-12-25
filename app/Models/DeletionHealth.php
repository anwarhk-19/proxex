<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** When the deletion engine last did its work: exactly one row. */
class DeletionHealth extends Model
{
    protected $table = 'deletion_health';

    public $incrementing = false;

    protected function casts(): array
    {
        return [
            'swept_at' => 'immutable_datetime',
            'checked_at' => 'immutable_datetime',
            'queue_stalled_at' => 'immutable_datetime',
            'alerted_at' => 'immutable_datetime',
        ];
    }

    public static function current(): self
    {
        return self::query()->findOrFail(1);
    }

    /** @param array<string, mixed> $values */
    public static function note(array $values): void
    {
        self::query()->whereKey(1)->update($values);
    }
}
