<?php

namespace App\Tenancy;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Scope;

class ShopScope implements Scope
{
    public function apply(Builder $builder, Model $model): void
    {
        $context = app(ShopContext::class);

        if ($context->isPlatformWide()) {
            return;
        }

        $shopId = $context->shopId() ?? throw MissingShopContext::for($model::class);

        $builder->where($model->qualifyColumn('shop_id'), $shopId);
    }
}
