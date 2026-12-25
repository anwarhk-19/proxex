<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Settings of the whole platform: exactly one row. Retention is in PrivacySetting. */
class PlatformSetting extends Model
{
    public $incrementing = false;

    protected function casts(): array
    {
        return [
            'orders_paused' => 'boolean',
            'subscription_required' => 'boolean',
            'trial_days' => 'integer',
            'grace_days' => 'integer',
        ];
    }

    public static function current(): self
    {
        return self::query()->findOrFail(1);
    }

    /** @return array{email: ?string, phone: ?string} */
    public function support(): array
    {
        return ['email' => $this->support_email, 'phone' => $this->support_phone];
    }
}
