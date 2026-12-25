<?php

namespace App\Models;

use App\Enums\ColorMode;
use App\Enums\PaperSize;
use App\Enums\Sides;
use App\Tenancy\BelongsToShop;
use Database\Factories\PrintPriceFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class PrintPrice extends Model
{
    use BelongsToShop;

    /** @use HasFactory<PrintPriceFactory> */
    use HasFactory;

    protected $fillable = [
        'paper_size',
        'color_mode',
        'sides',
        'price_per_page_minor',
        'is_available',
    ];

    protected function casts(): array
    {
        return [
            'paper_size' => PaperSize::class,
            'color_mode' => ColorMode::class,
            'sides' => Sides::class,
            'price_per_page_minor' => 'integer',
            'is_available' => 'boolean',
        ];
    }
}
