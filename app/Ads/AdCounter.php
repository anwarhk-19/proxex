<?php

namespace App\Ads;

use App\Models\Ad;
use App\Models\PlatformSetting;
use Illuminate\Support\Facades\DB;

class AdCounter
{
    public function view(Ad $ad): void
    {
        $this->add($ad, 'views');
    }

    public function click(Ad $ad): void
    {
        $this->add($ad, 'clicks');
    }

    /** @param 'views'|'clicks' $what */
    private function add(Ad $ad, string $what): void
    {
        DB::table('ad_daily_stats')->upsert(
            [['ad_id' => $ad->id, 'date' => now(PlatformSetting::current()->timezone)->toDateString(), $what => 1]],
            ['ad_id', 'date'],
            [$what => DB::raw("{$what} + 1")],
        );
    }
}
