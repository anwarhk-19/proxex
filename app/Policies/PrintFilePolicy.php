<?php

namespace App\Policies;

use App\Enums\PrintOrderStatus;
use App\Models\PrintFile;
use App\Models\PrintOrder;
use App\Models\User;
use App\Tenancy\ShopContext;

/**
 * What signed-in users may do with a customer's document.
 *
 * Downloading, deleting and extending retention are refused for everyone,
 * the Master Admin included. Do not add conditions to them: only customers
 * (through their own session) and the deletion engine remove files.
 */
class PrintFilePolicy
{
    public function __construct(private readonly ShopContext $context) {}

    public function preview(User $user, PrintFile $file): bool
    {
        if (! $file->isAccessible() || $file->print_order_id === null) {
            return false;
        }

        // The file says which shop to look in; the order policy decides whether the user belongs there.
        $order = $this->context->runPlatformWide(fn () => PrintOrder::query()->find($file->print_order_id));

        return $order !== null && $order->submitted_at !== null
            && $order->status !== PrintOrderStatus::Cancelled && $user->can('view', $order);
    }

    public function print(User $user, PrintFile $file): bool
    {
        return $this->preview($user, $file);
    }

    public function download(): bool
    {
        return false;
    }

    public function delete(): bool
    {
        return false;
    }

    public function extendRetention(): bool
    {
        return false;
    }
}
