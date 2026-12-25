<?php

namespace Tests\Feature\Customer;

use App\Enums\PrintOrderStatus;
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

    public function test_a_file_starts_simple_and_keeps_the_chosen_options(): void
    {
        $this->upload($this->url, $this->pdf(10));
        $this->assertDatabaseHas('print_order_items', ['paper_size' => 'a4', 'color_mode' => 'bw', 'sides' => 'single', 'copies' => 1, 'pages_to_print' => 10]);

        $this->put("{$this->url}/files/{$this->latestFile()->public_id}", $this->printOptions(['color_mode' => 'color', 'paper_size' => 'a3', 'copies' => 3, 'page_selection' => ' 5, 1-3,2 ']))
            ->assertSessionHasNoErrors();

        $this->assertDatabaseHas('print_order_items', ['color_mode' => 'color', 'paper_size' => 'a3', 'page_selection' => '1-3,5', 'pages_to_print' => 4, 'copies' => 3]);
    }

    public function test_impossible_options_are_refused(): void
    {
        $this->upload($this->url, $this->pdf(3));
        $address = "{$this->url}/files/{$this->latestFile()->public_id}";

        $this->put($address, $this->printOptions(['copies' => 101]))->assertSessionHasErrors('copies');
        $this->put($address, $this->printOptions(['copies' => 0]))->assertSessionHasErrors('copies');
        $this->put($address, $this->printOptions(['page_selection' => '1-4']))->assertSessionHasErrors('page_selection');
        $this->put($address, $this->printOptions(['page_selection' => 'all']))->assertSessionHasErrors('page_selection');
        $this->put($address, $this->printOptions(['paper_size' => 'a4; drop']))->assertSessionHasErrors('paper_size');
        $this->assertDatabaseHas('print_order_items', ['copies' => 1, 'paper_size' => 'a4', 'page_selection' => null, 'pages_to_print' => 3]);
    }

    public function test_sending_an_order(): void
    {
        $this->upload($this->url);
        $this->travel(5)->minutes();
        $this->upload($this->url);

        $this->post("{$this->url}/order")->assertSessionHasNoErrors();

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
        $this->post("{$this->url}/order")->assertSessionHasNoErrors();
        $this->post("{$this->url}/order")->assertSessionHasErrors('order');

        $this->assertDatabaseCount('print_orders', 1);
    }

    public function test_options_are_fixed_once_sent(): void
    {
        $this->upload($this->url);
        $file = $this->latestFile();
        $this->post("{$this->url}/order");

        $this->put("{$this->url}/files/{$file->public_id}", $this->printOptions(['copies' => 50]))->assertStatus(409);
        $this->assertDatabaseHas('print_order_items', ['copies' => 1]);
    }

    public function test_an_order_with_an_expired_file_cannot_be_sent(): void
    {
        $this->upload($this->url);
        $this->travel(31)->minutes();

        $this->post("{$this->url}/order")->assertSessionHasErrors('order');
    }

    public function test_a_second_order_can_follow_the_first(): void
    {
        $this->upload($this->url);
        $this->post("{$this->url}/order");
        $this->upload($this->url, $this->pdf(2));

        $this->get($this->url)->assertInertia(fn ($page) => $page->where('draft.items.0.pageCount', 2)->has('orders', 1));
    }
}
