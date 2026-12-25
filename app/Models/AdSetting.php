<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** The advertising networks in use: exactly one row. */
class AdSetting extends Model
{
    public $incrementing = false;

    public static function current(): self
    {
        return self::query()->findOrFail(1);
    }
}
