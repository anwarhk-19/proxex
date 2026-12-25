<?php

namespace App\Models;

use App\Enums\BillingInterval;
use App\Models\Concerns\HasPublicId;
use Database\Factories\PlanFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Plan extends Model
{
    /** @use HasFactory<PlanFactory> */
    use HasFactory;

    use HasPublicId;

    protected $fillable = [
        'code',
        'name',
        'description',
        'billing_interval',
        'price_minor',
        'currency',
        'max_branches',
        'max_employees',
        'max_orders_per_month',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'billing_interval' => BillingInterval::class,
            'price_minor' => 'integer',
            'is_active' => 'boolean',
        ];
    }

    /** @return HasMany<Subscription, $this> */
    public function subscriptions(): HasMany
    {
        return $this->hasMany(Subscription::class);
    }
}
