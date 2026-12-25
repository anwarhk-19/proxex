<?php

namespace Tests\Feature\Customer;

use App\Enums\PrintOrderStatus;
use App\Models\PrintPrice;
use App\Models\PrintSetting;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\PrintsDocuments;
use Tests\TestCase;

class OrderingTest extends TestCase
{
    use PrintsDocuments, RefreshDatabase;

    private string $url;

    protected function setUp(): void
    {
        parent::setUp();
        $this->openShop();
        $this->url = $this->scan();
    }

    public function test_the_price_follows_the_options(): void
    {
        $this->platformWide(fn () => PrintSetting::query()->update(['service_fee_minor' => 100, 'tax_rate_bps' => 1800]));
        $this->upload($this->url, $this->pdf(10));
        $file = $this->latestFile();
        $this->assertSame([2000, 100, 378, 2478], $this->totals());

        $this->put("{$this->url}/files/{$file->public_id}", $this->printOptions(['color_mode' => 'color', 'copies' => 3, 'page_selection' => ' 5, 1-3,2 ']))
            ->assertSessionHasNoErrors();

        // 4 pages x 3 copies x Rs 10, plus the fee, plus 18% tax.
        $this->assertSame([12000, 100, 2178, 14278], $this->totals());
        $this->assertDatabaseHas('print_order_items', ['page_selection' => '1-3,5', 'pages_to_print' => 4, 'copies' => 3]);
    }

    public function test_small_orders_are_raised_to_the_minimum(): void
    {
        $this->platformWide(fn () => PrintSetting::query()->update(['service_fee_minor' => 100, 'minimum_order_minor' => 1000]));
        $this->upload($this->url);

        $this->assertSame([200, 800, 0, 1000], $this->totals());
    }

    public function test_impossible_options_are_refused(): void
    {
        $this->platformWide(fn () => PrintSetting::query()->update(['max_copies' => 5]));
        $this->upload($this->url, $this->pdf(3));
        $address = "{$this->url}/files/{$this->latestFile()->public_id}";

        $this->put($address, $this->printOptions(['copies' => 6]))->assertSessionHasErrors('copies');
        $this->put($address, $this->printOptions(['copies' => 0]))->assertSessionHasErrors('copies');
        $this->put($address, $this->printOptions(['page_selection' => '1-4']))->assertSessionHasErrors('page_selection');
        $this->put($address, $this->printOptions(['page_selection' => 'all']))->assertSessionHasErrors('page_selection');
        $this->put($address, $this->printOptions(['paper_size' => 'a4; drop']))->assertSessionHasErrors('paper_size');
        // Real options, but this shop has no price for them.
        $this->put($address, $this->printOptions(['paper_size' => 'a3']))->assertSessionHasErrors('options');
        $this->assertSame(600, $this->order()->total_minor);
    }

    public function test_sending_an_order(): void
    {
        $this->upload($this->url);
        $this->travel(5)->minutes();
        $this->upload($this->url);

        $this->post("{$this->url}/order", ['total' => 400])->assertSessionHasNoErrors();

        $order = $this->order();
        $this->assertSame(PrintOrderStatus::Pending, $order->status);
        $this->assertNotNull($order->submitted_at);
        $this->assertSame($this->printSession()->reference, $order->session_reference);
        // One deadline for the order: that of the file uploaded first.
        $deadlines = $this->platformWide(fn () => $order->files()->pluck('expires_at')->unique());
        $this->assertCount(1, $deadlines);
        $this->assertTrue($deadlines[0]->isBefore(now()->addMinutes(26)));

        $this->get($this->url)->assertInertia(fn ($page) => $page
            ->where('draft', null)->where('orders.0.reference', $order->reference)->where('orders.0.status', 'pending'));
    }

    public function test_sending_twice_creates_one_order(): void
    {
        $this->upload($this->url);
        $this->post("{$this->url}/order", ['total' => 200])->assertSessionHasNoErrors();
        $this->post("{$this->url}/order", ['total' => 200])->assertSessionHasErrors('order');

        $this->assertDatabaseCount('print_orders', 1);
    }

    public function test_options_are_fixed_once_sent(): void
    {
        $this->upload($this->url);
        $file = $this->latestFile();
        $this->post("{$this->url}/order", ['total' => 200]);

        $this->put("{$this->url}/files/{$file->public_id}", $this->printOptions(['copies' => 50]))->assertStatus(409);
        $this->assertSame(200, $this->order()->total_minor);
    }

    public function test_a_price_change_must_be_seen_before_sending(): void
    {
        $this->upload($this->url);
        $this->platformWide(fn () => PrintPrice::query()->where('color_mode', 'bw')->update(['price_per_page_minor' => 900]));

        $this->post("{$this->url}/order", ['total' => 200])->assertSessionHasErrors('order');
        $this->assertSame([PrintOrderStatus::Uploaded, 900], [$this->order()->status, $this->order()->total_minor]);

        $this->post("{$this->url}/order", ['total' => 900])->assertSessionHasNoErrors();
        $this->assertSame(PrintOrderStatus::Pending, $this->order()->status);
    }

    public function test_an_order_with_an_expired_file_cannot_be_sent(): void
    {
        $this->upload($this->url);
        $this->travel(31)->minutes();

        $this->post("{$this->url}/order", ['total' => 200])->assertSessionHasErrors('order');
    }

    public function test_a_second_order_can_follow_the_first(): void
    {
        $this->upload($this->url);
        $this->post("{$this->url}/order", ['total' => 200]);
        $this->upload($this->url, $this->pdf(2));

        $this->get($this->url)->assertInertia(fn ($page) => $page->where('draft.total', 400)->has('orders', 1));
    }

    /** @return array{int, int, int, int} */
    private function totals(): array
    {
        $order = $this->order();

        return [$order->subtotal_minor, $order->service_fee_minor, $order->tax_minor, $order->total_minor];
    }
}
