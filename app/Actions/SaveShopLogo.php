<?php

namespace App\Actions;

use App\Models\Shop;
use App\Support\CleanImage;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/** Stores a shop's logo, which is public branding and not a customer document. */
class SaveShopLogo
{
    private const MAX_OUTPUT_SIDE = 512;

    public function handle(Shop $shop, UploadedFile $upload): void
    {
        $path = 'logos/'.Str::random(40).'.png';
        Storage::disk('public')->put($path, CleanImage::redraw((string) $upload->get(), self::MAX_OUTPUT_SIDE, 'logo', 'png')->contents);

        $old = $shop->logo_path;
        $shop->forceFill(['logo_path' => $path])->save();
        $this->deleteFile($old);
    }

    public function remove(Shop $shop): void
    {
        $old = $shop->logo_path;
        $shop->forceFill(['logo_path' => null])->save();
        $this->deleteFile($old);
    }

    private function deleteFile(?string $path): void
    {
        if ($path !== null) {
            Storage::disk('public')->delete($path);
        }
    }
}
