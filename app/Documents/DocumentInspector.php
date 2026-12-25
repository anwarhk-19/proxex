<?php

namespace App\Documents;

use App\Enums\DocumentFormat;
use App\Enums\Orientation;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Process;
use Imagick;
use ImagickException;
use RuntimeException;

/**
 * Decides what an upload really is, from its contents. The name and type the
 * browser sends are only used to refuse a mismatch.
 */
class DocumentInspector
{
    private const EXTENSIONS = [
        'pdf' => DocumentFormat::Pdf,
        'jpg' => DocumentFormat::Jpg,
        'jpeg' => DocumentFormat::Jpg,
        'png' => DocumentFormat::Png,
    ];

    /** Enough for A3 at 300 dots per inch. Larger photos are scaled down to this. */
    private const MAX_IMAGE_SIDE = 5000;

    private const MAX_PIXELS = ['jpg' => 220_000_000, 'png' => 50_000_000];

    public function __construct(private readonly MalwareScanner $scanner) {}

    public function inspect(UploadedFile $upload): InspectedDocument
    {
        $path = $upload->getRealPath();
        $format = self::EXTENSIONS[strtolower($upload->getClientOriginalExtension())] ?? null;

        if ($path === false || $upload->getSize() === 0) {
            throw new RejectedDocument('This file is empty.');
        }

        if ($format === null) {
            throw new RejectedDocument('Only PDF, JPG and PNG files can be printed.');
        }

        if ($this->detect($path) !== $format) {
            throw new RejectedDocument('The contents of this file do not match its type. Export it again as PDF, JPG or PNG.');
        }

        $this->scanner->scan($path);

        return $format === DocumentFormat::Pdf ? $this->pdf($path) : $this->image($path, $format);
    }

    private function detect(string $path): ?DocumentFormat
    {
        return match ((new \finfo(FILEINFO_MIME_TYPE))->file($path)) {
            'application/pdf' => DocumentFormat::Pdf,
            'image/jpeg' => DocumentFormat::Jpg,
            'image/png' => DocumentFormat::Png,
            default => null,
        };
    }

    /**
     * The PDF is kept as uploaded. Scripts inside it never run: this site only
     * draws pages with PDF.js, with scripting off.
     */
    private function pdf(string $path): InspectedDocument
    {
        // A separate process with hard limits, so a hostile file cannot take the application down.
        $result = Process::timeout(15)->run(['prlimit', '--as=1073741824', '--cpu=10', 'pdfinfo', $path]);

        if (in_array($result->exitCode(), [126, 127], true)) {
            throw new RuntimeException('pdfinfo or prlimit is not installed.');
        }

        $isProtected = str_contains($result->errorOutput(), 'Incorrect password')
            || preg_match('/^Encrypted:\s+yes.*\bprint:no\b/m', $result->output()) === 1;

        if ($isProtected) {
            throw new RejectedDocument('This PDF is protected. Remove its password or printing restriction and try again.');
        }

        if (! $result->successful() || preg_match('/^Pages:\s+(\d+)$/m', $result->output(), $match) !== 1 || (int) $match[1] < 1) {
            throw new RejectedDocument('This PDF is damaged and cannot be opened.');
        }

        $limit = (int) config('proxex.uploads.max_pages_per_file');

        if ((int) $match[1] > $limit) {
            throw new RejectedDocument("This PDF has more than {$limit} pages. Split it into smaller files.");
        }

        $contents = fopen($path, 'rb') ?: throw new RuntimeException('Could not read the upload.');

        return new InspectedDocument(DocumentFormat::Pdf, (int) $match[1], (int) filesize($path), $contents, $this->pdfOrientation($result->output()));
    }

    /** From the first page, as `Page size: 842 x 595 pts` and `Page rot: 90`. */
    private function pdfOrientation(string $info): Orientation
    {
        if (preg_match('/^Page size:\s+([\d.]+) x ([\d.]+)/m', $info, $size) !== 1) {
            return Orientation::Portrait;
        }

        $isTurned = preg_match('/^Page rot:\s+(90|270)$/m', $info) === 1;
        [$width, $height] = $isTurned ? [$size[2], $size[1]] : [$size[1], $size[2]];

        return (float) $width > (float) $height ? Orientation::Landscape : Orientation::Portrait;
    }

    /**
     * Images are decoded and saved again. That removes hidden data such as the
     * place a photo was taken, and anything appended to the file.
     */
    private function image(string $path, DocumentFormat $format): InspectedDocument
    {
        // Reads only the header, so an enormous image is refused before it uses any memory.
        $size = @getimagesize($path);

        if ($size === false || $size[0] < 1 || $size[1] < 1) {
            throw new RejectedDocument('This image is damaged and cannot be opened.');
        }

        if (self::MAX_PIXELS[$format->value] < $size[0] * $size[1]) {
            throw new RejectedDocument('This image is too large. Save a smaller version and try again.');
        }

        try {
            $image = new Imagick;
            // Never spill a customer's picture into temporary files on disk.
            $image->setResourceLimit(Imagick::RESOURCETYPE_MAP, 0);
            $image->setResourceLimit(Imagick::RESOURCETYPE_DISK, 0);

            // Saves memory on very large photos. On small ones it would enlarge them.
            if ($format === DocumentFormat::Jpg && max($size[0], $size[1]) > 2 * self::MAX_IMAGE_SIDE) {
                $image->setOption('jpeg:size', self::MAX_IMAGE_SIDE.'x'.self::MAX_IMAGE_SIDE);
            }

            // The prefix forces the decoder, so ImageMagick never picks one by itself.
            $image->readImage(($format === DocumentFormat::Jpg ? 'jpeg:' : 'png:').$path);
            $image->autoOrient();

            if (max($image->getImageWidth(), $image->getImageHeight()) > self::MAX_IMAGE_SIDE) {
                $image->resizeImage(self::MAX_IMAGE_SIDE, self::MAX_IMAGE_SIDE, Imagick::FILTER_LANCZOS, 1, true);
            }

            $colour = $image->getImageProfiles('icc');
            $image->stripImage();

            if (isset($colour['icc'])) {
                $image->profileImage('icc', $colour['icc']);
            }

            if ($format === DocumentFormat::Jpg) {
                $image->setImageCompressionQuality(92);
            }

            $image->setImageFormat($format === DocumentFormat::Jpg ? 'jpeg' : 'png');
            $orientation = $image->getImageWidth() > $image->getImageHeight() ? Orientation::Landscape : Orientation::Portrait;
            $blob = $image->getImageBlob();
            $image->clear();
        } catch (ImagickException) {
            throw new RejectedDocument('This image is damaged or too large to open.');
        }

        // Not php://temp, which moves to a readable file on disk above 2 MB.
        $contents = fopen('php://memory', 'r+b') ?: throw new RuntimeException('Could not open memory.');
        fwrite($contents, $blob);
        rewind($contents);

        return new InspectedDocument($format, 1, strlen($blob), $contents, $orientation);
    }
}
