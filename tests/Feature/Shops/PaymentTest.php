<?php

namespace Tests\Feature\Shops;

use App\Enums\EmployeePermission;
use App\Events\OrderChanged;
use App\Models\Payment;
use App\Models\PaymentRefund;
use App\Models\PrintOrder;
use App\Models\Shop;
use App\Models\ShopBranch;
use App\Models\ShopEmployee;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\Concerns\PrintsDocuments;
use Tests\TestCase;

class PaymentTest extends TestCase
{
    use PrintsDocuments, RefreshDatabase;

    private PrintOrder $order;

    protected function setUp(): void
    {
        parent::setUp();
        $this->openShop();
        $this->order = $this->make();
        $this->actingAs($this->shop->owner);
    }

    private function make(array $values = [], ?Shop $shop = null): PrintOrder
    {
        return $this->platformWide(fn () => PrintOrder::factory()->for($shop ?? $this->shop)
            ->create(['status' => 'completed', 'submitted_at' => now(), 'print_session_id' => null, 'total_minor' => 5000, ...$values]));
    }

    private function url(?PrintOrder $order = null): string
    {
        return "/shops/{$this->shop->public_id}/orders/".($order ?? $this->order)->public_id;
    }

    private function payment(): Payment
    {
        return $this->platformWide(fn () => Payment::query()->latest('id')->firstOrFail());
    }

    private function paymentCount(): int
    {
        return $this->platformWide(fn () => Payment::query()->count());
    }

    /** @return array<string, mixed> */
    private function refund(string $amount, int $refunded = 0): array
    {
        return ['amount' => $amount, 'refunded' => $refunded, 'reason' => 'poor_print'];
    }

    private function employee(array $permissions, ?int $branchId = null): User
    {
        return $this->platformWide(fn () => ShopEmployee::factory()->for($this->shop)->create(['permissions' => $permissions, 'branch_id' => $branchId])->user);
    }

    public function test_a_payment_is_recorded_once_for_the_orders_own_total(): void
    {
        Event::fake([OrderChanged::class]);
        $this->get($this->url())->assertInertia(fn ($page) => $page->where('order.payment', 'unpaid')->where('order.isPayable', true)->where('canRecordPayments', true));

        $this->post($this->url().'/payments', ['method' => 'upi', 'amount' => 1, 'amount_minor' => 1])->assertSessionHasNoErrors();
        $this->post($this->url().'/payments', ['method' => 'cash'])->assertSessionHasErrors('payment');

        $payment = $this->payment();
        $this->assertSame([1, 5000, 'upi', 'paid', $this->shop->owner->id], [$this->paymentCount(), $payment->amount_minor, $payment->method->value, $payment->status->value, $payment->recorded_by]);
        $this->get($this->url())->assertInertia(fn ($page) => $page->where('order.payment', 'paid')->where('order.isPayable', false)
            ->where('payments.0.by', $this->shop->owner->name));
        $this->get("/shops/{$this->shop->public_id}/orders?list=completed")->assertInertia(fn ($page) => $page->where('orders.0.payment', 'paid'));
        $this->assertDatabaseHas('audit_logs', ['action' => 'payment.recorded', 'subject_public_id' => $this->order->public_id]);
        Event::assertDispatched(OrderChanged::class);
    }

    #[TestWith(['online'])]
    #[TestWith(['card'])]
    #[TestWith([null])]
    public function test_staff_can_only_record_cash_and_upi(?string $method): void
    {
        $this->post($this->url().'/payments', ['method' => $method])->assertSessionHasErrors('method');
        $this->assertSame(0, $this->paymentCount());
    }

    #[TestWith([['status' => 'cancelled']])]
    #[TestWith([['status' => 'expired']])]
    #[TestWith([['status' => 'deleted']])]
    #[TestWith([['total_minor' => 0]])]
    public function test_orders_that_owe_nothing_cannot_be_paid(array $values): void
    {
        $order = $this->make($values);

        $this->post($this->url($order).'/payments', ['method' => 'cash'])->assertSessionHasErrors('payment');
        $this->assertSame(0, $this->paymentCount());
    }

    public function test_refunds_never_exceed_the_payment(): void
    {
        $this->post($this->url().'/payments', ['method' => 'cash']);
        $url = "{$this->url()}/payments/{$this->payment()->public_id}/refund";

        $this->post($url, $this->refund('50.01'))->assertSessionHasErrors('amount');
        $this->post($url, $this->refund('0'))->assertSessionHasErrors('amount');
        $this->post($url, $this->refund('-5'))->assertSessionHasErrors('amount');
        $this->post($url, ['amount' => '5', 'refunded' => 0, 'reason' => 'Asha, 98450 00000'])->assertSessionHasErrors('reason');

        $this->post($url, $this->refund('20.50'))->assertSessionHasNoErrors();
        $this->assertSame(['partially_refunded', 2050], [$this->payment()->status->value, $this->payment()->refunded_minor]);
        // The same form sent twice.
        $this->post($url, $this->refund('20.50'))->assertSessionHasErrors('amount');
        $this->post($url, $this->refund('29.51', 2050))->assertSessionHasErrors('amount');

        $this->post($url, $this->refund('29.50', 2050))->assertSessionHasNoErrors();
        $this->assertSame(['refunded', 5000], [$this->payment()->status->value, $this->payment()->refunded_minor]);
        $this->assertSame([2050, 2950], $this->platformWide(fn () => PaymentRefund::query()->orderBy('id')->pluck('amount_minor')->all()));
        $this->post($url, $this->refund('1', 5000))->assertSessionHasErrors('amount');

        // Recorded by mistake, so the right one can follow.
        $this->post($this->url().'/payments', ['method' => 'upi'])->assertSessionHasNoErrors();
        $this->get($this->url())->assertInertia(fn ($page) => $page->where('order.payment', 'paid')->has('payments', 2)->has('payments.0.refunds', 2));
    }

    public function test_a_cancelled_order_can_still_be_refunded(): void
    {
        $this->post($this->url().'/payments', ['method' => 'cash']);
        $this->platformWide(fn () => $this->order->forceFill(['status' => 'cancelled'])->save());

        $this->post("{$this->url()}/payments/{$this->payment()->public_id}/refund", $this->refund('50'))->assertSessionHasNoErrors();
    }

    public function test_recording_needs_the_permission_and_the_right_branch(): void
    {
        $branch = $this->platformWide(fn () => ShopBranch::factory()->for($this->shop)->create(['is_primary' => false]));
        $this->post($this->url().'/payments', ['method' => 'cash']);
        $refund = "{$this->url()}/payments/{$this->payment()->public_id}/refund";
        $open = $this->make();

        $this->flushSession();
        $this->actingAs($this->employee([EmployeePermission::UpdateOrderStatus->value]));
        $this->get($this->url($open))->assertInertia(fn ($page) => $page->where('canRecordPayments', false));
        $this->post($this->url($open).'/payments', ['method' => 'cash'])->assertForbidden();
        $this->post($refund, $this->refund('1'))->assertForbidden();

        $this->flushSession();
        $this->actingAs($this->employee([EmployeePermission::RecordPayments->value], $branch->id));
        $this->post($this->url($open).'/payments', ['method' => 'cash'])->assertForbidden();

        $this->flushSession();
        $this->actingAs($this->employee([EmployeePermission::RecordPayments->value]));
        $this->post($this->url($open).'/payments', ['method' => 'cash'])->assertSessionHasNoErrors();
        $this->post($refund, $this->refund('1'))->assertSessionHasNoErrors();
    }

    public function test_payments_of_another_shop_or_order_cannot_be_reached(): void
    {
        $this->post($this->url().'/payments', ['method' => 'cash']);
        $mine = $this->payment()->public_id;
        $other = $this->make();
        $this->post("{$this->url($other)}/payments/{$mine}/refund", $this->refund('1'))->assertNotFound();

        $foreign = $this->make([], Shop::factory()->create());
        $this->post($this->url($foreign).'/payments', ['method' => 'cash'])->assertNotFound();

        $this->flushSession();
        $this->actingAs(Shop::factory()->create()->owner);
        $this->post("{$this->url()}/payments/{$mine}/refund", $this->refund('1'))->assertNotFound();
        $this->assertSame(0, $this->payment()->refunded_minor);
    }

    public function test_the_customer_sees_whether_the_order_is_paid_and_nothing_more(): void
    {
        $this->flushSession();
        $url = $this->scan();
        $this->upload($url);
        $this->post("{$url}/order", ['total' => 200])->assertSessionHasNoErrors();
        $this->get($url)->assertInertia(fn ($page) => $page->where('orders.0.payment', 'unpaid'));

        $this->platformWide(fn () => Payment::factory()->for($this->shop)->create(['print_order_id' => $this->order()->id, 'status' => 'paid', 'paid_at' => now()]));
        $this->get($url)->assertInertia(fn ($page) => $page->where('orders.0.payment', 'paid')->missing('orders.0.payments')->missing('payments'));
    }
}
