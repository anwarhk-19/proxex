<?php

namespace App\Models;

use App\Enums\ShopStatus;
use App\Enums\SubscriptionStatus;
use App\Models\Concerns\HasPublicId;
use Database\Factories\ShopFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;

/** The tenant. Ownership and status are not mass assignable. */
class Shop extends Model
{
    /** @use HasFactory<ShopFactory> */
    use HasFactory;

    use HasPublicId, SoftDeletes;

    protected $fillable = [
        'name',
        'slug',
        'email',
        'phone',
        'address_line1',
        'address_line2',
        'city',
        'state',
        'postal_code',
        'country',
        'timezone',
        'currency',
        'tax_number',
        'logo_path',
        'brand_color',
    ];

    protected function casts(): array
    {
        return [
            'status' => ShopStatus::class,
            'activated_at' => 'immutable_datetime',
            'suspended_at' => 'immutable_datetime',
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_id');
    }

    /** @return HasMany<ShopBranch, $this> */
    public function branches(): HasMany
    {
        return $this->hasMany(ShopBranch::class);
    }

    /** @return HasMany<ShopEmployee, $this> */
    public function employees(): HasMany
    {
        return $this->hasMany(ShopEmployee::class);
    }

    /** @return HasMany<Printer, $this> */
    public function printers(): HasMany
    {
        return $this->hasMany(Printer::class);
    }

    /** @return HasMany<QrCode, $this> */
    public function qrCodes(): HasMany
    {
        return $this->hasMany(QrCode::class);
    }

    /** @return HasOne<PrintSetting, $this> */
    public function printSettings(): HasOne
    {
        return $this->hasOne(PrintSetting::class);
    }

    /** @return HasMany<PrintPrice, $this> */
    public function prices(): HasMany
    {
        return $this->hasMany(PrintPrice::class);
    }

    /** @return HasMany<PrintOrder, $this> */
    public function orders(): HasMany
    {
        return $this->hasMany(PrintOrder::class);
    }

    /** @return HasMany<Subscription, $this> */
    public function subscriptions(): HasMany
    {
        return $this->hasMany(Subscription::class);
    }

    /** @return HasOne<Subscription, $this> the running one. The database allows only one. */
    public function subscription(): HasOne
    {
        return $this->hasOne(Subscription::class)->whereIn('status', [SubscriptionStatus::Trialing, SubscriptionStatus::Active, SubscriptionStatus::PastDue]);
    }
}
