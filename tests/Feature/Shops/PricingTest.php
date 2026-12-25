<?php

namespace Tests\Feature\Shops;

use App\Models\PrintSetting;
use App\Models\Shop;
use App\Models\ShopEmployee;
use App\Support\Money;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PricingTest extends TestCase
{
    use RefreshDatabase;

    private Shop $shop;

    private string $url;

    protected function setUp(): void
    {
        parent::setUp();
        $this->shop = Shop::factory()->create();
        $this->platformWide(fn () => PrintSetting::factory()->for($this->shop)->create());
        $this->url = "/shops/{$this->shop->public_id}/pricing";
    }

    /** @return array<string, mixed> */
    private function form(string $price): array
    {
        return [
            'accepts_orders' => true, 'service_fee' => '1.5', 'minimum_order' => '0', 'tax_rate' => '18', 'max_copies' => 50, 'customer_message' => null,
            'prices' => [['paper_size' => 'a4', 'color_mode' => 'bw', 'sides' => 'single', 'price' => $price]],
        ];
    }

    public function test_prices_are_saved_as_whole_paise(): void
    {
        $this->actingAs($this->shop->owner)->put($this->url, $this->form('2.05'))->assertSessionHasNoErrors();

        $this->assertDatabaseHas('print_prices', ['shop_id' => $this->shop->id, 'price_per_page_minor' => 205, 'is_available' => true]);
        $this->assertDatabaseHas('print_settings', ['shop_id' => $this->shop->id, 'service_fee_minor' => 150, 'tax_rate_bps' => 1800]);
        $this->get($this->url)->assertInertia(fn ($page) => $page->has('prices', 12)->where('prices.0.price', '2.05'));
    }

    public function test_an_empty_price_withdraws_the_option(): void
    {
        $this->actingAs($this->shop->owner)->put($this->url, $this->form('2'));
        $this->put($this->url, $this->form(''))->assertSessionHasNoErrors();

        $this->assertDatabaseHas('print_prices', ['shop_id' => $this->shop->id, 'is_available' => false]);
    }

    public function test_bad_amounts_are_refused(): void
    {
        $this->actingAs($this->shop->owner);

        foreach (['-1', '1.234', '1e5', 'abc', '99999999'] as $price) {
            $this->put($this->url, $this->form($price))->assertSessionHasErrors('prices.0.price');
        }
        $this->put($this->url, [...$this->form('1'), 'tax_rate' => '101'])->assertSessionHasErrors('tax_rate');
    }

    public function test_employees_need_the_permission(): void
    {
        $employee = $this->platformWide(fn () => ShopEmployee::factory()->for($this->shop)->create());

        $this->actingAs($employee->user)->get($this->url)->assertForbidden();
        $this->put($this->url, $this->form('1'))->assertForbidden();
    }

    public function test_money_conversion_is_exact(): void
    {
        foreach (['0' => 0, '0.1' => 10, '0.29' => 29, '19.99' => 1999, '1.1' => 110] as $text => $minor) {
            $this->assertSame($minor, Money::toMinor((string) $text));
        }
        $this->assertSame('19.09', Money::toDecimal(1909));
    }
}
