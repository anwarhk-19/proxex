<?php

namespace App\Actions;

use App\Models\Shop;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Stores a shop's logo, which is public branding and not a customer document.
 *
 * The upload is never kept. It is decoded and drawn into a new PNG, which
 * drops metadata and anything hidden in the original file.
 */
class SaveShopLogo
{
    private const MAX_INPUT_SIDE = 4000;

    private const MAX_OUTPUT_SIDE = 512;

    public function handle(Shop $shop, UploadedFile $upload): void
    {
        $path = 'logos/'.Str::random(40).'.png';
        Storage::disk('public')->put($path, $this->redraw((string) $upload->get()));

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

    private function redraw(string $contents): string
    {
        // Reads the header only, so a huge image is refused before it takes any memory.
        $info = @getimagesizefromstring($contents);

        if ($info === false || ! in_array($info[2], [IMAGETYPE_PNG, IMAGETYPE_JPEG, IMAGETYPE_WEBP], true)) {
            throw ValidationException::withMessages(['logo' => 'Use a PNG, JPG or WebP image.']);
        }

        if (max($info[0], $info[1]) > self::MAX_INPUT_SIDE) {
            throw ValidationException::withMessages(['logo' => 'Use an image no larger than 4000 × 4000 pixels.']);
        }

        $source = @imagecreatefromstring($contents);

        if ($source === false) {
            throw ValidationException::withMessages(['logo' => 'This image is damaged. Try another file.']);
        }

        [$width, $height] = [imagesx($source), imagesy($source)];
        $scale = min(1, self::MAX_OUTPUT_SIDE / max($width, $height));
        $newWidth = max(1, (int) round($width * $scale));
        $newHeight = max(1, (int) round($height * $scale));

        $canvas = imagecreatetruecolor($newWidth, $newHeight);
        imagealphablending($canvas, false);
        imagesavealpha($canvas, true);
        imagecopyresampled($canvas, $source, 0, 0, 0, 0, $newWidth, $newHeight, $width, $height);

        ob_start();
        imagepng($canvas);

        return (string) ob_get_clean();
    }
}
