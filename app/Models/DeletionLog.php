<?php

namespace App\Models;

use App\Enums\DeletionStatus;
use App\Enums\DeletionTrigger;
use App\Models\Concerns\HasPublicId;
use App\Tenancy\BelongsToShop;
use Database\Factories\DeletionLogFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/** Proof that a file was deleted. Never store a file name or storage path here. */
class DeletionLog extends Model
{
    use BelongsToShop, HasPublicId;

    /** @use HasFactory<DeletionLogFactory> */
    use HasFactory;

    protected function casts(): array
    {
        return [
            'trigger' => DeletionTrigger::class,
            'status' => DeletionStatus::class,
            'due_at' => 'immutable_datetime',
            'last_attempt_at' => 'immutable_datetime',
            'verified_at' => 'immutable_datetime',
            'alerted_at' => 'immutable_datetime',
        ];
    }
}
