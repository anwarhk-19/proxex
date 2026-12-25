<?php

namespace Tests\Feature\Shops;

use App\Events\OrderChanged;
use App\Models\PrintSession;
use App\Models\Shop;
use App\Models\ShopBranch;
use App\Models\ShopEmployee;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Illuminate\Testing\TestResponse;
use Tests\Concerns\PrintsDocuments;
use Tests\TestCase;

class LiveUpdatesTest extends TestCase
{
    use PrintsDocuments, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['broadcasting.default' => 'reverb', 'broadcasting.connections.reverb' => [
            'driver' => 'reverb', 'key' => 'test-key', 'secret' => 'test-secret', 'app_id' => 'test',
            'options' => ['host' => '127.0.0.1', 'port' => 1, 'scheme' => 'http', 'useTLS' => false],
        ]]);
        // The channels were registered on the connection the test suite normally uses.
        require base_path('routes/channels.php');
        Event::fake([OrderChanged::class]);
        $this->openShop();
    }

    private function listen(string $channel, string $url = '/broadcasting/auth'): TestResponse
    {
        return $this->postJson($url, ['socket_id' => '123.456', 'channel_name' => "private-{$channel}"]);
    }

    public function test_only_members_may_listen_to_a_shop(): void
    {
        $channel = "shop.{$this->shop->public_id}";
        $this->listen($channel)->assertUnauthorized();

        $this->actingAs($this->shop->owner)->listen($channel)->assertOk()->assertJsonStructure(['auth']);

        foreach ([Shop::factory()->create()->owner, User::factory()->masterAdmin()->create()] as $outsider) {
            $this->flushSession();
            $this->actingAs($outsider)->listen($channel)->assertForbidden();
        }

        $this->flushSession();
        $this->shop->forceFill(['status' => 'suspended'])->save();
        $this->actingAs($this->shop->owner)->listen($channel)->assertForbidden();
    }

    public function test_a_branch_employee_may_only_listen_to_their_branch(): void
    {
        [$mine, $other] = $this->platformWide(fn () => [ShopBranch::factory()->for($this->shop)->create(), ShopBranch::factory()->for($this->shop)->create()]);
        $foreign = $this->platformWide(fn () => ShopBranch::factory()->create());
        $employee = $this->platformWide(fn () => ShopEmployee::factory()->for($this->shop)->create(['branch_id' => $mine->id]));
        $this->actingAs($employee->user);
        $shop = "shop.{$this->shop->public_id}";

        $this->listen("{$shop}.branch.{$mine->public_id}")->assertOk();
        $this->listen("{$shop}.branch.{$other->public_id}")->assertForbidden();
        $this->listen("{$shop}.branch.{$foreign->public_id}")->assertForbidden();
        $this->listen($shop)->assertForbidden();
        $this->get("/shops/{$this->shop->public_id}")
            ->assertInertia(fn ($page) => $page->where('live.channel', "{$shop}.branch.{$mine->public_id}"));

        $this->platformWide(fn () => $employee->forceFill(['is_active' => false])->save());
        $this->listen("{$shop}.branch.{$mine->public_id}")->assertForbidden();
    }

    public function test_a_customer_may_only_listen_to_their_own_session(): void
    {
        $url = $this->scan();
        $mine = 'session.'.basename($url);
        $other = $this->platformWide(fn () => PrintSession::factory()->for($this->shop)->create());

        $this->listen($mine, "{$url}/live")->assertOk()->assertJsonStructure(['auth']);
        $this->listen("session.{$other->public_id}", "{$url}/live")->assertForbidden();
        $this->listen("shop.{$this->shop->public_id}", "{$url}/live")->assertForbidden();
        $this->listen("session.{$other->public_id}", "/print/{$other->public_id}/live")->assertStatus(410);
        // Being a customer gives no staff access.
        $this->listen("shop.{$this->shop->public_id}")->assertUnauthorized();
    }

    public function test_sending_an_order_announces_it_without_private_details(): void
    {
        $url = $this->scan();
        $this->upload($url, $this->pdf(1, 'secret name.pdf'));
        Event::assertNotDispatched(OrderChanged::class);

        $this->post("{$url}/order", ['total' => 200])->assertSessionHasNoErrors();

        Event::assertDispatchedTimes(OrderChanged::class, 1);
        Event::assertDispatched(OrderChanged::class, function (OrderChanged $event) use ($url): bool {
            $order = $this->order();
            $this->assertSame(['id' => $order->public_id, 'reference' => $order->reference, 'status' => 'pending', 'isNew' => true], $event->broadcastWith());
            $names = array_map(fn ($channel) => $channel->name, $event->broadcastOn());
            $this->assertSame(["private-shop.{$this->shop->public_id}", 'private-session.'.basename($url)], $names);
            $this->assertStringNotContainsString('secret', serialize($event));

            return true;
        });
    }

    public function test_every_later_step_is_announced(): void
    {
        $url = $this->scan();
        $this->upload($url);
        $this->post("{$url}/order", ['total' => 200]);
        $order = "/shops/{$this->shop->public_id}/orders/{$this->order()->public_id}";
        $this->actingAs($this->shop->owner);
        $this->post("{$order}/accept");
        $this->post("{$order}/print");
        $this->post("{$order}/print/result", ['printed' => true]);
        $this->travel(61)->seconds();
        $this->artisan('proxex:erase-expired');

        $statuses = Event::dispatched(OrderChanged::class)->map(fn ($arguments) => $arguments[0]->status)->all();
        // The last one says that the files are gone.
        $this->assertSame(['pending', 'accepted', 'printing', 'completed', 'completed'], $statuses);
        $this->assertCount(1, Event::dispatched(OrderChanged::class, fn (OrderChanged $event) => $event->isNew));
    }

    public function test_an_order_is_accepted_even_when_the_live_server_is_down(): void
    {
        config(['queue.default' => 'redis', 'queue.connections.redis.queue' => 'test-'.uniqid()]);
        Event::swap(Event::getFacadeRoot()->dispatcher);
        $url = $this->scan();
        $this->upload($url);

        $this->post("{$url}/order", ['total' => 200])->assertSessionHasNoErrors();

        $this->assertSame('pending', $this->order()->status->value);
        $this->app['queue']->connection()->clear(config('queue.connections.redis.queue'));
    }

    public function test_pages_work_without_live_updates(): void
    {
        config(['broadcasting.default' => 'log']);

        $this->get($this->scan())->assertOk()->assertInertia(fn ($page) => $page->where('live', null));
        $this->actingAs($this->shop->owner)->get("/shops/{$this->shop->public_id}")->assertInertia(fn ($page) => $page->where('live', null));
    }
}
