<?php

namespace App\Ads;

use App\Models\Ad;

/** Chooses one ad for a page. It knows the date, and nothing about the customer or their files. */
class AdPicker
{
    /** @return array{id: string, kind: string, image: ?string, alt: ?string, width: int, height: int}|null */
    public function pick(): ?array
    {
        $ad = Ad::query()->running()->inRandomOrder()->first();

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
