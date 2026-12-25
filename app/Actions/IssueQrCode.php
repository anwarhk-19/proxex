<?php

namespace App\Actions;

use App\Enums\QrCodeStatus;
use App\Models\QrCode;
use App\Models\Shop;
use App\Models\User;
use App\Support\AuditLogger;
use App\Tenancy\ShopContext;
use Illuminate\Support\Facades\DB;

/**
 * Gives the shop a new QR code. The old one is revoked in the same transaction,
 * so a poster with it stops working the moment the new one exists.
 */
class IssueQrCode
{
    public function __construct(private readonly AuditLogger $audit, private readonly ShopContext $context) {}

    public function handle(User $actor, Shop $shop): QrCode
    {
        return $this->context->runFor($shop, fn (): QrCode => DB::transaction(function () use ($actor, $shop): QrCode {
            // Two requests at once take turns here.
            Shop::query()->whereKey($shop->id)->lockForUpdate()->firstOrFail();

            QrCode::query()->where('status', QrCodeStatus::Active)->get()->each(function (QrCode $old) use ($actor, $shop): void {
                $old->forceFill(['status' => QrCodeStatus::Revoked, 'revoked_at' => now()])->save();
                $this->audit->record('qr_code.revoked', $actor, $shop, $old);
            });

            $code = new QrCode;
            $code->forceFill(['shop_id' => $shop->id, 'status' => QrCodeStatus::Active])->save();
            $this->audit->record('qr_code.issued', $actor, $shop, $code);

            return $code;
        }));
    }
}
