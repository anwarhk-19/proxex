<?php

namespace App\Tenancy;

use LogicException;

class CrossShopWrite extends LogicException
{
    public static function for(string $model): self
    {
        return new self("Refused to write [{$model}] outside the current shop.");
    }
}
