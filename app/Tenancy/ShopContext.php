<?php

namespace App\Tenancy;

use App\Models\Shop;
use Closure;

/**
 * The shop the current request or job is serving.
 *
 * Bound as a scoped singleton, so it is reset between requests and between
 * queued jobs. With no shop set, shop-owned models refuse to run at all: a
 * forgotten context is an error, never a query over every shop.
 */
class ShopContext
{
    private ?int $shopId = null;

    private bool $platformWide = false;

    public function enter(Shop $shop): void
    {
        $this->shopId = $shop->id;
        $this->platformWide = false;
    }

    public function shopId(): ?int
    {
        return $this->shopId;
    }

    public function isPlatformWide(): bool
    {
        return $this->platformWide;
    }

    /**
     * Run a callback as one shop, then restore the previous context.
     *
     * @template T
     *
     * @param  Closure(): T  $callback
     * @return T
     */
    public function runFor(Shop $shop, Closure $callback): mixed
    {
        return $this->swap($shop->id, false, $callback);
    }

    /**
     * Run a callback across every shop. Only for Master Admin features,
     * system jobs, and resolving which shop a token or login belongs to.
     *
     * @template T
     *
     * @param  Closure(): T  $callback
     * @return T
     */
    public function runPlatformWide(Closure $callback): mixed
    {
        return $this->swap(null, true, $callback);
    }

    /**
     * @template T
     *
     * @param  Closure(): T  $callback
     * @return T
     */
    private function swap(?int $shopId, bool $platformWide, Closure $callback): mixed
    {
        [$previousShop, $previousWide] = [$this->shopId, $this->platformWide];
        [$this->shopId, $this->platformWide] = [$shopId, $platformWide];

        try {
            return $callback();
        } finally {
            [$this->shopId, $this->platformWide] = [$previousShop, $previousWide];
        }
    }
}
