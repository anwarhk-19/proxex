<?php

namespace Tests\Feature\Shops;

use App\Enums\PrintOrderStatus;
use App\Models\PrintFile;
use App\Models\PrintOrder;
use App\Models\Shop;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\PrintsDocuments;
use Tests\TestCase;

class OrderListTest extends TestCase
{
    use PrintsDocuments, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->openShop();
    }

    private function make(string $status, bool $withFile = true, ?Shop $shop = null): PrintOrder
    {
        return $this->platformWide(function () use ($status, $withFile, $shop): PrintOrder {
            $shop ??= $this->shop;
            $order = PrintOrder::factory()->for($shop)->create(['status' => $status, 'print_session_id' => null]);

            if ($withFile) {
                PrintFile::factory()->for($shop)->create(['print_order_id' => $order->id]);
            }

            return $order;
        });
    }

    /** @return list<string> */
    private function references(string $query = ''): array
    {
        return array_column($this->get("/orders?{$query}")->assertOk()->inertiaPage()['props']['orders'], 'reference');
    }

    public function test_every_sent_order_is_in_exactly_one_list(): void
    {
        $orders = collect(PrintOrderStatus::cases())->mapWithKeys(fn ($status) => [$status->value => $this->make($status->value)]);
        $orders['uploaded']->forceFill(['submitted_at' => null])->saveQuietly();
        $withoutFile = $this->make('pending', withFile: false);
        $this->make('pending', shop: Shop::factory()->create());
        $this->actingAs($this->shop->owner);
        $of = fn (string ...$names) => array_map(fn ($name) => $orders[$name]->reference, $names);

        $this->assertEqualsCanonicalizing($of('pending', 'printing'), $this->references());
        $this->assertEqualsCanonicalizing([...$of('completed', 'cancelled', 'expired', 'deleted'), $withoutFile->reference], $this->references('list=done'));
        $this->get('/orders?list=nonsense')->assertInertia(fn ($page) => $page->where('list', 'waiting')->where('waiting', 2));
    }

    public function test_history_is_split_into_pages(): void
    {
        for ($i = 0; $i < 26; $i++) {
            $this->make('completed', withFile: false);
        }
        $this->actingAs($this->shop->owner);

        $this->assertCount(25, $this->references('list=done'));
        $this->assertCount(1, $this->references('list=done&page=2'));
    }

    public function test_cancelling_closes_the_files_to_the_shop_but_never_deletes_them(): void
    {
        $customer = $this->scan();
        $this->upload($customer, $this->pdf(1, 'private.pdf'));
        $this->post("{$customer}/order");
        $file = $this->latestFile();
        $address = "/orders/{$this->order()->public_id}";
        $this->actingAs($this->shop->owner);
        $link = $this->get("{$address}/files/{$file->public_id}/open")->json('url');

        $this->post("{$address}/cancel")->assertSessionHasNoErrors();

        $this->get($link)->assertForbidden();
        $this->get("{$address}/files/{$file->public_id}/open")->assertForbidden();
        $this->get($address)->assertOk()->assertDontSee('private.pdf');
        $this->get('/orders?list=done')->assertOk()->assertDontSee('private.pdf');
        // The deadline is untouched, and the customer keeps control until then.
        $this->assertTrue($this->latestFile()->expires_at->equalTo($file->expires_at));
        $this->get($customer)->assertInertia(fn ($page) => $page->where('orders.0.status', 'cancelled')->where('orders.0.items.0.name', 'private.pdf'));
        $this->delete("{$customer}/files/{$file->public_id}")->assertSessionHas('notice', 'File deleted.');
        $this->assertSame(PrintOrderStatus::Cancelled, $this->order()->status);
    }

    public function test_an_overdue_deletion_is_shown_to_the_shop(): void
    {
        $this->make('pending');
        $this->travel(1)->hours();

        $this->actingAs($this->shop->owner)->get('/orders')->assertInertia(fn ($page) => $page->where('deletionProblems', 1));
        $this->app['auth']->forgetGuards();
        $this->flushSession();
        $this->get('/')->assertInertia(fn ($page) => $page->where('deletionProblems', null));
    }
}
