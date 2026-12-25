<?php

namespace App\Tenancy;

use LogicException;

/** Shop-owned data was touched without saying which shop is being served. */
class MissingShopContext extends LogicException
{
    public static function for(string $model): self
    {
        return new self("No shop context is set for [{$model}].");
    }
}
