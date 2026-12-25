<?php

namespace App\Models;

use App\Enums\ColorMode;
use App\Enums\DocumentFormat;
use App\Enums\Orientation;
use App\Enums\PaperSize;
use App\Enums\Sides;
use App\Models\Concerns\HasPublicId;
use App\Tenancy\BelongsToShop;
use Database\Factories\PrintOrderItemFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** What was ordered. Kept after the file is deleted, so it holds no file name. */
class PrintOrderItem extends Model
{
    use BelongsToShop, HasPublicId;

    /** @use HasFactory<PrintOrderItemFactory> */
    use HasFactory;

    protected $fillable = [
        'page_selection',
        'copies',
        'paper_size',
        'color_mode',
        'orientation',
        'sides',
    ];

    protected function casts(): array
    {
        return [
            'format' => DocumentFormat::class,
            'paper_size' => PaperSize::class,
            'color_mode' => ColorMode::class,
            'orientation' => Orientation::class,
            'sides' => Sides::class,
            'page_count' => 'integer',
            'pages_to_print' => 'integer',
            'copies' => 'integer',
            'unit_price_minor' => 'integer',
            'amount_minor' => 'integer',
        ];
    }

    /** @return BelongsTo<PrintOrder, $this> */
    public function order(): BelongsTo
    {
        return $this->belongsTo(PrintOrder::class, 'print_order_id');
    }

    /** @return BelongsTo<PrintFile, $this> */
    public function file(): BelongsTo
    {
        return $this->belongsTo(PrintFile::class, 'print_file_id');
    }
}
