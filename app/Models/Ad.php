<?php

namespace App\Models;

use App\Enums\AdKind;
use App\Models\Concerns\HasPublicId;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Support\Facades\Storage;

/** Belongs to the platform, not to a shop. */
class Ad extends Model
{
    use HasPublicId;

    protected function casts(): array
    {
        return [
            'kind' => AdKind::class,
            'starts_on' => 'immutable_date',
            'ends_on' => 'immutable_date',
            'is_active' => 'boolean',
        ];
    }

    /** @param Builder<$this> $query */
    #[Scope]
    protected function running(Builder $query): void
    {
        $today = now(PlatformSetting::current()->timezone)->toDateString();

        $query->where('is_active', true)->where('starts_on', '<=', $today)
            ->where(fn (Builder $query) => $query->whereNull('ends_on')->orWhere('ends_on', '>=', $today));
    }

    /**
     * None means every shop. Removed shops still count, or an ad meant only for one of them would spread to all.
     *
     * @return BelongsToMany<Shop, $this>
     */
    public function shops(): BelongsToMany
    {
        return $this->belongsToMany(Shop::class)->withTrashed();
    }

    public function imageUrl(): ?string
    {
        return $this->image_path === null
            ? null
            : (string) parse_url(Storage::disk('public')->url($this->image_path), PHP_URL_PATH);
    }
}
