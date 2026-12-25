<?php

namespace App\Actions;

use App\Enums\PrintFileStatus;
use App\Enums\PrintOrderStatus;
use App\Models\PrintFile;
use App\Models\PrintOrder;
use App\Models\PrintSession;
use App\Ordering\CustomerSessions;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class SubmitOrder
{
    public function __construct(private readonly CustomerSessions $sessions) {}

    public function handle(PrintSession $session): PrintOrder
    {
        return DB::transaction(function () use ($session): PrintOrder {
            $order = PrintOrder::query()->where('print_session_id', $session->id)
                ->where('status', PrintOrderStatus::Uploaded)->lockForUpdate()->first();
            $files = $order === null ? collect() : PrintFile::query()->where('print_order_id', $order->id)
                ->where('status', PrintFileStatus::Stored)->lockForUpdate()->get();

            if ($order === null || $files->isEmpty()) {
                throw ValidationException::withMessages(['order' => 'There is nothing to send. Add a file first.']);
            }

            if ($files->contains(fn (PrintFile $file) => ! $file->isAccessible())) {
                throw ValidationException::withMessages(['order' => 'One of your files has expired. Remove it or upload it again.']);
            }

            // One deadline for the whole order: the earliest. This can shorten a file's life, never extend it.
            PrintFile::query()->whereKey($files->modelKeys())->update(['expires_at' => $files->min('expires_at')]);
            $order->forceFill(['status' => PrintOrderStatus::Pending, 'submitted_at' => now()])->save();
            $this->sessions->touch($session);

            return $order;
        }, attempts: 3);
    }
}
