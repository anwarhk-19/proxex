<?php

namespace App\Actions;

use App\Enums\QrCodeStatus;
use App\Models\QrCode;
use App\Models\Shop;
use App\Models\ShopBranch;
use App\Models\User;
use App\Support\AuditLogger;
use Illuminate\Support\Facades\DB;

/**
 * Gives a shop, or one of its branches, a new QR code.
 *
 * Any active code for the same place is revoked in the same transaction, so a
 * poster with the old code stops working the moment the new one exists.
 * Requires the shop's context.
 */
class IssueQrCode
{
    public function __construct(private readonly AuditLogger $audit) {}

    public function handle(User $actor, Shop $shop, ?ShopBranch $branch = null): QrCode
    {
        return DB::transaction(function () use ($actor, $shop, $branch): QrCode {
            // Two people replacing a code at once take turns here.
            Shop::query()->whereKey($shop->id)->lockForUpdate()->firstOrFail();

            QrCode::query()->where('branch_id', $branch?->id)->where('status', QrCodeStatus::Active)->get()
                ->each(fn (QrCode $old) => $this->revoke($actor, $shop, $old));

            $code = new QrCode;
            $code->forceFill([
                'shop_id' => $shop->id,
                'branch_id' => $branch?->id,
                'status' => QrCodeStatus::Active,
                'created_by' => $actor->id,
            ])->save();

            $this->audit->record('qr_code.issued', $actor, $shop, $code);

            return $code;
        });
    }

    public function revoke(User $actor, Shop $shop, QrCode $code): void
    {
        DB::transaction(function () use ($actor, $shop, $code): void {
            $code->forceFill([
                'status' => QrCodeStatus::Revoked,
                'revoked_at' => now(),
                'revoked_by' => $actor->id,
            ])->save();

            $this->audit->record('qr_code.revoked', $actor, $shop, $code);
        });
    }
}
