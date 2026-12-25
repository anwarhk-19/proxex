<?php

namespace App\Models;

use App\Enums\PaperSize;
use App\Models\Concerns\HasPublicId;
use App\Tenancy\BelongsToShop;
use Database\Factories\PrinterFactory;
use Illuminate\Database\Eloquent\Casts\AsEnumCollection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Collection;

/** @property Collection<int, PaperSize> $paper_sizes */
class Printer extends Model
{
    use BelongsToShop, HasPublicId, SoftDeletes;

    /** @use HasFactory<PrinterFactory> */
    use HasFactory;

    protected $fillable = [
        'name',
        'model',
        'location',
        'supports_color',
        'supports_duplex',
        'paper_sizes',
        'is_default',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'supports_color' => 'boolean',
            'supports_duplex' => 'boolean',
            'paper_sizes' => AsEnumCollection::of(PaperSize::class),
            'is_default' => 'boolean',
            'is_active' => 'boolean',
        ];
    }

    /** @return BelongsTo<ShopBranch, $this> */
    public function branch(): BelongsTo
    {
        return $this->belongsTo(ShopBranch::class, 'branch_id');
    }
}
