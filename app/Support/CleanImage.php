<?php

namespace App\Support;

use Illuminate\Validation\ValidationException;

/**
 * A public image, such as a logo or an ad. Never a customer document.
 *
 * The upload is never kept. It is decoded and drawn into a new image, which
 * drops metadata and anything hidden in the original file.
 */
final readonly class CleanImage
{
    private const MAX_INPUT_SIDE = 4000;

    private function __construct(public string $contents, public int $width, public int $height) {}

    /** @param 'png'|'webp' $format */
    public static function redraw(string $contents, int $maxSide, string $field, string $format): self
    {
        // Reads the header only, so a huge image is refused before it takes any memory.
        $info = @getimagesizefromstring($contents);

        if ($info === false || ! in_array($info[2], [IMAGETYPE_PNG, IMAGETYPE_JPEG, IMAGETYPE_WEBP], true)) {
            throw ValidationException::withMessages([$field => 'Use a PNG, JPG or WebP image.']);
        }

        if (max($info[0], $info[1]) > self::MAX_INPUT_SIDE) {
            throw ValidationException::withMessages([$field => 'Use an image no larger than 4000 × 4000 pixels.']);
        }

        $source = @imagecreatefromstring($contents);

        if ($source === false) {
            throw ValidationException::withMessages([$field => 'This image is damaged. Try another file.']);
        }

        [$width, $height] = [imagesx($source), imagesy($source)];
        $scale = min(1, $maxSide / max($width, $height));
        $newWidth = max(1, (int) round($width * $scale));
        $newHeight = max(1, (int) round($height * $scale));

        $canvas = imagecreatetruecolor($newWidth, $newHeight);
        imagealphablending($canvas, false);
        imagesavealpha($canvas, true);
        imagecopyresampled($canvas, $source, 0, 0, 0, 0, $newWidth, $newHeight, $width, $height);

        ob_start();
        $format === 'webp' ? imagewebp($canvas, null, 82) : imagepng($canvas);

        return new self((string) ob_get_clean(), $newWidth, $newHeight);
    }
}
