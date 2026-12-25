<?php

namespace App\Support;

use App\Models\QrCode;
use BaconQrCode\Common\ErrorCorrectionLevel;
use BaconQrCode\Renderer\Image\ImageBackEndInterface;
use BaconQrCode\Renderer\Image\ImagickImageBackEnd;
use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;

class QrImage
{
    /** The address customers open. It is what the printed code contains. */
    public function url(QrCode $code): string
    {
        return route('customer.scan', $code->token);
    }

    public function svg(QrCode $code): string
    {
        return $this->write($code, 600, new SvgImageBackEnd);
    }

    public function png(QrCode $code): string
    {
        return $this->write($code, 1200, new ImagickImageBackEnd('png'));
    }

    private function write(QrCode $code, int $size, ImageBackEndInterface $backEnd): string
    {
        // Four modules of white space is what the QR standard asks for. Level Q still
        // scans when about a quarter of the code is scratched or covered.
        $renderer = new ImageRenderer(new RendererStyle($size, 4), $backEnd);

        return (new Writer($renderer))->writeString($this->url($code), ecLevel: ErrorCorrectionLevel::Q());
    }
}
