<?php

namespace Tests\Feature\Tenancy;

use App\Models\Shop;
use App\Tenancy\ShopContext;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/** Leaves its shop context set on purpose, to show the next job starts clean. */
class ContextProbe implements ShouldQueue
{
    use Queueable;

    /** @var list<int|null> */
    public static array $seen = [];

    public function __construct(private readonly ?int $shopId) {}

    public function handle(ShopContext $context): void
    {
        if ($this->shopId !== null) {
            $context->enter(Shop::query()->findOrFail($this->shopId));
        }

        self::$seen[] = $context->shopId();
    }
}
