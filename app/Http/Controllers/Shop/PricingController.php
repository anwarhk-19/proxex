<?php

namespace App\Http\Controllers\Shop;

use App\Enums\ColorMode;
use App\Enums\EmployeePermission;
use App\Enums\PaperSize;
use App\Enums\Sides;
use App\Models\PrintPrice;
use App\Models\PrintSetting;
use App\Models\Shop;
use App\Support\AuditLogger;
use App\Support\Money;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class PricingController
{
    public function edit(Shop $shop): Response
    {
        Gate::authorize(EmployeePermission::ManagePricing->value, $shop);
        $settings = PrintSetting::query()->firstOrFail();
        $prices = PrintPrice::query()->where('is_available', true)->get();

        return Inertia::render('Shop/Pricing', [
            'currency' => $shop->currency,
            'settings' => [
                'accepts_orders' => $settings->accepts_orders,
                'service_fee' => Money::toDecimal($settings->service_fee_minor),
                'minimum_order' => Money::toDecimal($settings->minimum_order_minor),
                'tax_rate' => Money::toDecimal($settings->tax_rate_bps),
                'max_copies' => $settings->max_copies,
                'customer_message' => $settings->customer_message,
            ],
            'prices' => collect(PaperSize::cases())->flatMap(fn (PaperSize $paper) => collect(ColorMode::cases())
                ->flatMap(fn (ColorMode $color) => collect(Sides::cases())->map(function (Sides $sides) use ($paper, $color, $prices): array {
                    $price = $prices->first(fn (PrintPrice $price) => $price->paper_size === $paper
                        && $price->color_mode === $color && $price->sides === $sides);

                    return [
                        'paper_size' => $paper->value,
                        'color_mode' => $color->value,
                        'sides' => $sides->value,
                        'price' => $price === null ? '' : Money::toDecimal($price->price_per_page_minor),
                    ];
                }))),
        ]);
    }

    public function update(Request $request, Shop $shop, AuditLogger $audit): RedirectResponse
    {
        Gate::authorize(EmployeePermission::ManagePricing->value, $shop);
        $amount = ['required', 'string', 'regex:'.Money::PATTERN];
        $data = $request->validate([
            'accepts_orders' => ['required', 'boolean'],
            'service_fee' => $amount,
            'minimum_order' => $amount,
            'tax_rate' => [...$amount, 'numeric', 'max:100'],
            'max_copies' => ['required', 'integer', 'min:1', 'max:1000'],
            'customer_message' => ['nullable', 'string', 'max:500'],
            'prices' => ['required', 'array', 'max:12'],
            'prices.*.paper_size' => ['required', Rule::enum(PaperSize::class)],
            'prices.*.color_mode' => ['required', Rule::enum(ColorMode::class)],
            'prices.*.sides' => ['required', Rule::enum(Sides::class)],
            // Blank means the shop does not offer it.
            'prices.*.price' => ['nullable', 'string', 'regex:'.Money::PATTERN],
        ], ['regex' => 'Enter an amount like 2 or 2.50.']);

        DB::transaction(function () use ($request, $shop, $data, $audit): void {
            PrintSetting::query()->firstOrFail()->update([
                'accepts_orders' => $data['accepts_orders'],
                'service_fee_minor' => Money::toMinor($data['service_fee']),
                'minimum_order_minor' => Money::toMinor($data['minimum_order']),
                'tax_rate_bps' => Money::toMinor($data['tax_rate']),
                'max_copies' => $data['max_copies'],
                'customer_message' => $data['customer_message'] ?? null,
            ]);

            foreach ($data['prices'] as $row) {
                $price = PrintPrice::query()->firstOrNew([
                    'paper_size' => $row['paper_size'], 'color_mode' => $row['color_mode'], 'sides' => $row['sides'],
                ]);
                $offered = filled($row['price'] ?? null);
                $price->is_available = $offered;
                $price->price_per_page_minor = $offered ? Money::toMinor($row['price']) : ($price->exists ? $price->price_per_page_minor : 0);
                $price->save();
            }

            $audit->record('pricing.updated', $request->user(), $shop);
        });

        return back()->with('notice', 'Prices saved. They apply to orders that have not been sent yet.');
    }
}
