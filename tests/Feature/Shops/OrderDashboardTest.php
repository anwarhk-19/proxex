<?php

namespace Tests\Feature\Shops;

use App\Enums\EmployeePermission;
use App\Enums\PrintOrderStatus;
use App\Models\PrintFile;
use App\Models\PrintOrder;
use App\Models\Shop;
use App\Models\ShopBranch;
use App\Models\ShopEmployee;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\PrintsDocuments;
use Tests\TestCase;

class OrderDashboardTest extends TestCase
{
    use PrintsDocuments, RefreshDatabase;

    private string $url;

    protected function setUp(): void
    {
        parent::setUp();
        $this->openShop();
        $this->url = "/shops/{$this->shop->public_id}";
    }

    private function make(string $status, array $values = [], ?Shop $shop = null): PrintOrder
    {
        return $this->platformWide(fn () => PrintOrder::factory()->for($shop ?? $this->shop)
            ->create(['status' => $status, 'submitted_at' => now(), 'print_session_id' => null, ...$values]));
    }

    /** @return list<string> */
    private function references(string $query): array
    {
        return array_column($this->get("{$this->url}/orders?{$query}")->assertOk()->inertiaPage()['props']['orders'], 'reference');
    }

    public function test_every_sent_order_is_in_exactly_one_list(): void
    {
        $orders = collect(PrintOrderStatus::cases())->mapWithKeys(fn ($status) => [$status->value => $this->make($status->value)]);
        $orders['uploaded']->forceFill(['submitted_at' => null])->saveQuietly();
        $retry = $this->make('failed');
        $this->platformWide(function () use ($retry): void {
            $file = PrintFile::factory()->for($this->shop)->create(['expires_at' => now()->addMinutes(5)]);
            $file->forceFill(['print_order_id' => $retry->id])->save();
        });
        $this->make('pending', [], Shop::factory()->create());
        $this->actingAs($this->shop->owner);
        $of = fn (string ...$names) => array_map(fn ($name) => $orders[$name]->reference, $names);

        $this->assertEqualsCanonicalizing($of('pending'), $this->references('list=new'));
        $this->assertEqualsCanonicalizing([...$of('accepted'), $retry->reference], $this->references('list=pending'));
        $this->assertEqualsCanonicalizing($of('printing'), $this->references('list=printing'));
        $this->assertEqualsCanonicalizing($of('completed'), $this->references('list=completed'));
        $this->assertEqualsCanonicalizing($of('cancelled', 'expired', 'deleted', 'failed'), $this->references('list=cancelled'));
        $this->assertEqualsCanonicalizing([...$of('pending', 'accepted', 'printing'), $retry->reference], $this->references(''));
        $this->get("{$this->url}/orders")->assertInertia(fn ($page) => $page
            ->where('counts', ['new' => 1, 'pending' => 2, 'printing' => 1])->where('newOrders', 1));
        $this->get("{$this->url}/orders?list=nonsense")->assertSessionHasErrors('list');
    }

    public function test_searching_covers_all_lists_of_this_shop_only(): void
    {
        $done = $this->make('completed', ['reference' => 'PX-FINDME22']);
        $this->make('completed', ['reference' => 'PX-OTHER222']);
        $this->make('completed', ['reference' => 'PX-FINDME33'], Shop::factory()->create());
        $this->actingAs($this->shop->owner);

        $this->assertSame([$done->reference], $this->references('search=findme'));
        $this->assertSame([], $this->references('search=%25%25X_Y'));
    }

    public function test_history_is_split_into_pages(): void
    {
        for ($i = 0; $i < 26; $i++) {
            $this->make('completed');
        }
        $this->actingAs($this->shop->owner);

        $this->assertCount(25, $this->references('list=completed'));
        $this->assertCount(1, $this->references('list=completed&page=2'));
    }

    public function test_the_overview_counts_by_the_shops_own_day(): void
    {
        $this->shop->forceFill(['timezone' => 'Asia/Kolkata'])->save();
        // 00:30 on 10 March in Kolkata, still 9 March in UTC.
        $this->travelTo('2026-03-09 19:00:00');
        $this->make('completed', ['completed_at' => now(), 'total_minor' => 500]);
        $this->make('completed', ['submitted_at' => now()->subHour(), 'completed_at' => now()->subHour(), 'total_minor' => 700]);
        $this->make('completed', ['submitted_at' => now()->subMonth(), 'completed_at' => now()->subMonth(), 'total_minor' => 9000]);
        $this->make('cancelled', ['total_minor' => 4000]);
        $this->make('pending', ['total_minor' => 4000]);

        $this->actingAs($this->shop->owner)->get($this->url)->assertInertia(fn ($page) => $page
            ->where('today', ['received' => 3, 'completed' => 1, 'cancelled' => 1])
            ->where('revenue', ['today' => 500, 'month' => 1200])
            ->where('counts.new', 1)->has('next', 1));
    }

    public function test_revenue_is_hidden_without_the_reports_permission(): void
    {
        $plain = $this->platformWide(fn () => ShopEmployee::factory()->for($this->shop)->create());
        $trusted = $this->platformWide(fn () => ShopEmployee::factory()->for($this->shop)->allowedTo(EmployeePermission::ViewReports)->create());

        $this->actingAs($plain->user)->get($this->url)->assertInertia(fn ($page) => $page->where('revenue', null));
        $this->flushSession();
        $this->actingAs($trusted->user)->get($this->url)->assertInertia(fn ($page) => $page->where('revenue.today', 0));
    }

    public function test_a_branch_employee_only_counts_their_own_branch(): void
    {
        [$mine, $other] = $this->platformWide(fn () => [ShopBranch::factory()->for($this->shop)->create(), ShopBranch::factory()->for($this->shop)->create()]);
        $this->make('pending', ['branch_id' => $mine->id]);
        $this->make('pending', ['branch_id' => $other->id]);
        $this->make('pending');
        $employee = $this->platformWide(fn () => ShopEmployee::factory()->for($this->shop)->create(['branch_id' => $mine->id]));

        $this->actingAs($employee->user)->get($this->url)
            ->assertInertia(fn ($page) => $page->where('counts.new', 1)->where('today.received', 1)->where('newOrders', 1));
    }

    public function test_accepting_and_cancelling_need_the_permission(): void
    {
        $order = $this->make('pending');
        $plain = $this->platformWide(fn () => ShopEmployee::factory()->for($this->shop)->create());
        $allowed = $this->platformWide(fn () => ShopEmployee::factory()->for($this->shop)->allowedTo(EmployeePermission::UpdateOrderStatus)->create());
        $address = "{$this->url}/orders/{$order->public_id}";

        $this->actingAs($plain->user);
        $this->post("{$address}/accept")->assertForbidden();
        $this->post("{$address}/cancel")->assertForbidden();

        $this->flushSession();
        $this->actingAs($allowed->user)->post("{$address}/accept")->assertSessionHasNoErrors();
        $this->assertSame(PrintOrderStatus::Accepted, $this->order()->status);
        $this->post("{$address}/accept")->assertSessionHasErrors('order');
        $this->post("{$address}/cancel")->assertSessionHasNoErrors();
        $this->post("{$address}/cancel")->assertSessionHasErrors('order');
        $this->post("{$address}/print")->assertSessionHasErrors('order');
        $this->assertDatabaseHas('audit_logs', ['action' => 'order.cancelled', 'actor_id' => $allowed->user_id]);
    }

    public function test_cancelling_closes_the_files_to_the_shop_but_never_deletes_them(): void
    {
        $customer = $this->scan();
        $this->upload($customer, $this->pdf(1, 'private.pdf'));
        $this->post("{$customer}/order", ['total' => 200]);
        $file = $this->latestFile();
        $address = "{$this->url}/orders/{$this->order()->public_id}";
        $this->actingAs($this->shop->owner);
        $link = $this->get("{$address}/files/{$file->public_id}/open")->json('url');

        $this->post("{$address}/cancel")->assertSessionHasNoErrors();

        $this->get($link)->assertForbidden();
        $this->get("{$address}/files/{$file->public_id}/open")->assertForbidden();
        $this->get($address)->assertOk()->assertDontSee('private.pdf');
        // The deadline is untouched, and the customer keeps control until then.
        $this->assertTrue($this->latestFile()->expires_at->equalTo($file->expires_at));
        $this->get($customer)->assertInertia(fn ($page) => $page->where('orders.0.status', 'cancelled')->where('orders.0.items.0.name', 'private.pdf'));
        $this->delete("{$customer}/files/{$file->public_id}")->assertSessionHas('notice', 'File deleted.');
        $this->assertSame(PrintOrderStatus::Cancelled, $this->order()->status);
    }

    public function test_printing_orders_cannot_be_cancelled(): void
    {
        $order = $this->make('printing');

        $this->actingAs($this->shop->owner)->post("{$this->url}/orders/{$order->public_id}/cancel")->assertSessionHasErrors('order');
    }
}
