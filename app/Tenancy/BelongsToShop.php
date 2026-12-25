<?php

namespace App\Tenancy;

use App\Models\Shop;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Limits a model to the current shop, for reads and for writes.
 *
 * Query-builder writes (DB::table, insert, upsert) skip model events. The
 * composite (shop_id, id) foreign keys are the second line of defence there.
 */
trait BelongsToShop
{
    public static function bootBelongsToShop(): void
    {
        static::addGlobalScope(new ShopScope);

        static::creating(function (Model $model): void {
            if ($model->getAttribute('shop_id') === null) {
                $model->setAttribute('shop_id', app(ShopContext::class)->shopId());
            }

            self::guardShopWrite($model);
        });

        static::updating(function (Model $model): void {
            if ($model->isDirty('shop_id')) {
                throw CrossShopWrite::for($model::class);
            }

            self::guardShopWrite($model);
        });

        static::deleting(fn (Model $model) => self::guardShopWrite($model));
    }

    /** @return BelongsTo<Shop, $this> */
    public function shop(): BelongsTo
    {
        return $this->belongsTo(Shop::class);
    }

    private static function guardShopWrite(Model $model): void
    {
        $context = app(ShopContext::class);
        $shopId = $model->getAttribute('shop_id');

        if ($shopId === null || ($context->shopId() === null && ! $context->isPlatformWide())) {
            throw MissingShopContext::for($model::class);
        }

        if (! $context->isPlatformWide() && (int) $shopId !== $context->shopId()) {
            throw CrossShopWrite::for($model::class);
        }
    }
}
