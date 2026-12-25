<?php

namespace App\Models\Concerns;

use Illuminate\Database\Eloquent\Concerns\HasUlids;

/** Keeps numeric keys internal: URLs and payloads use the ULID in public_id. */
trait HasPublicId
{
    use HasUlids;

    /** @return list<string> */
    public function uniqueIds(): array
    {
        return ['public_id'];
    }

    public function getRouteKeyName(): string
    {
        return 'public_id';
    }

    protected function initializeHasPublicId(): void
    {
        $this->makeHidden('id');
    }
}
