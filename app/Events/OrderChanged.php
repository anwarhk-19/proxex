<?php

namespace App\Events;

use App\Models\PrintOrder;
use App\Models\PrintSession;
use App\Models\Shop;
use App\Models\ShopBranch;
use App\Support\LiveConnection;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * Tells open pages that an order changed, so they fetch it again.
 *
 * The message carries a public id, the reference and the status, and nothing
 * else. Never add file names, addresses or amounts: every page must get those
 * through a normal request, where access is checked again.
 *
 * Sent through the queue, so an order never fails because Reverb is down.
 */
class OrderChanged implements ShouldBroadcast, ShouldDispatchAfterCommit
{
    use Dispatchable;

    /** @param list<string> $channels */
    public function __construct(
        public array $channels,
        public string $orderId,
        public string $reference,
        public string $status,
        public bool $isNew,
    ) {}

    /** Requires the shop's context. */
    public static function announce(PrintOrder $order, bool $isNew = false): void
    {
        // Until the customer sends it, an order is nobody else's business.
        if ($order->submitted_at === null) {
            return;
        }

        $shop = Shop::withTrashed()->findOrFail($order->shop_id);
        $branch = $order->branch_id === null ? null : ShopBranch::query()->findOrFail($order->branch_id);
        $session = $order->print_session_id === null ? null : PrintSession::query()->find($order->print_session_id);

        self::dispatch(array_values(array_filter([
            LiveConnection::shopChannel($shop),
            $branch === null ? null : LiveConnection::shopChannel($shop, $branch),
            $session === null ? null : LiveConnection::sessionChannel($session),
        ])), $order->public_id, $order->reference, $order->status->value, $isNew);
    }

    /** @return list<PrivateChannel> */
    public function broadcastOn(): array
    {
        return array_map(fn (string $name) => new PrivateChannel($name), $this->channels);
    }

    public function broadcastAs(): string
    {
        return 'order.changed';
    }

    /** @return array<string, mixed> */
    public function broadcastWith(): array
    {
        return ['id' => $this->orderId, 'reference' => $this->reference, 'status' => $this->status, 'isNew' => $this->isNew];
    }
}
