<?php

namespace App\Documents;

use App\Enums\DocumentFormat;
use App\Enums\Orientation;

/** An upload that passed inspection, ready to be stored. */
final readonly class InspectedDocument
{
    /** @param resource $contents */
    public function __construct(
        public DocumentFormat $format,
        public int $pageCount,
        public int $sizeBytes,
        public mixed $contents,
        public Orientation $orientation,
    ) {}
}
