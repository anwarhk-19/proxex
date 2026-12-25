<?php

namespace App\Ads;

use App\Models\Ad;
use App\Models\Shop;
use Illuminate\Database\Eloquent\Builder;

/** Chooses one ad for a page. It knows the shop and the date, and nothing about the customer or their files. */
class AdPicker
{
    /** @return array{id: string, kind: string, image: ?string, alt: ?string, width: int, height: int}|null */
    public function pick(?Shop $shop): ?array
    {
        $ad = Ad::query()->running()
            ->where(fn (Builder $query) => $query->whereDoesntHave('shops')
                ->when($shop, fn (Builder $query, Shop $shop) => $query->orWhereHas('shops', fn (Builder $query) => $query->whereKey($shop->id))))
            ->inRandomOrder()->first();

        return $ad === null ? null : [
            'id' => $ad->public_id,
            'kind' => $ad->kind->value,
            'image' => $ad->imageUrl(),
            'alt' => $ad->alt_text,
            'width' => $ad->width,
            'height' => $ad->height,
        ];
    }
}
