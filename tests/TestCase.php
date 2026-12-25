<?php

namespace Tests;

use App\Tenancy\ShopContext;
use Closure;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    /**
     * Arrange data without a shop context, as a system job would.
     *
     * @template T
     *
     * @param  Closure(): T  $callback
     * @return T
     */
    protected function platformWide(Closure $callback): mixed
    {
        return app(ShopContext::class)->runPlatformWide($callback);
    }
}
