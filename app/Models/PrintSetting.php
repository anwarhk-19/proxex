<?php

namespace App\Models;

use App\Tenancy\BelongsToShop;
use Database\Factories\PrintSettingFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/** A shop's own ordering preferences. Retention and privacy are never configured here. */
class PrintSetting extends Model
{
    use BelongsToShop;

    /** @use HasFactory<PrintSettingFactory> */
    use HasFactory;

    protected $fillable = [
        'accepts_orders',
        'accepts_cash',
        'accepts_upi',
        'accepts_online',
        'upi_id',
        'minimum_order_minor',
        'service_fee_minor',
        'tax_rate_bps',
        'max_copies',
        'customer_message',
    ];

    protected function casts(): array
    {
        return [
            'accepts_orders' => 'boolean',
            'accepts_cash' => 'boolean',
            'accepts_upi' => 'boolean',
            'accepts_online' => 'boolean',
            'minimum_order_minor' => 'integer',
            'service_fee_minor' => 'integer',
            'tax_rate_bps' => 'integer',
            'max_copies' => 'integer',
        ];
    }
}
