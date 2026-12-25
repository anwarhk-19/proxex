<?php

namespace App\Support;

use App\Models\Shop;
use Illuminate\Support\Facades\Storage;

/** Shapes a shop for the pages, so internal columns are never sent by accident. */
class ShopData
{
    /** @return array<string, string|null> */
    public static function profile(Shop $shop): array
    {
        return $shop->only([
            'name', 'email', 'phone', 'address_line1', 'address_line2', 'city', 'state',
            'postal_code', 'tax_number', 'timezone', 'brand_color',
        ]);
    }

    /**
     * What anyone holding the shop's QR code may see.
     *
     * @return array{name: string, logo: ?string, brandColor: ?string, phone: ?string, address: ?string}
     */
    public static function publicCard(Shop $shop): array
    {
        $address = array_filter([$shop->address_line1, $shop->address_line2, $shop->city, $shop->state, $shop->postal_code]);

        return [
            'name' => $shop->name,
            'logo' => self::logoUrl($shop),
            'brandColor' => $shop->brand_color,
            'phone' => $shop->phone,
            'address' => $address === [] ? null : implode(', ', $address),
        ];
    }

    public static function logoUrl(Shop $shop): ?string
    {
        // A relative address keeps the image on this site, whatever APP_URL says.
        return $shop->logo_path === null
            ? null
            : (string) parse_url(Storage::disk('public')->url($shop->logo_path), PHP_URL_PATH);
    }
}
