<?php

namespace App\Actions;

use App\Enums\PrintFailure;
use App\Enums\PrintFileStatus;
use App\Enums\PrintJobStatus;
use App\Enums\PrintOrderStatus;
use App\Jobs\EraseDocument;
use App\Models\PrintJob;
use App\Models\PrintOrder;
use App\Models\PrivacySetting;
use App\Models\User;
use App\Support\AuditLogger;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Stores what the operator says happened. The browser cannot tell us whether
 * paper came out, so nothing here is ever assumed.
 *
 * Success starts the deletion countdown. After a failure the files keep their
 * original deadline, so the order can be tried again until then.
 */
class RecordPrintResult
{
    public function __construct(private readonly AuditLogger $audit) {}

    /** @param PrintFailure|null $failure null when everything was printed */
    public function handle(PrintOrder $order, User $operator, ?PrintFailure $failure): void
    {
        DB::transaction(function () use ($order, $operator, $failure): void {
            $order = PrintOrder::query()->lockForUpdate()->findOrFail($order->id);
            $job = PrintJob::query()->where('print_order_id', $order->id)
                ->where('status', PrintJobStatus::Printing)->latest('id')->first();

            if ($order->status !== PrintOrderStatus::Printing || $job === null) {
                throw ValidationException::withMessages(['order' => 'The result of this order is already recorded.']);
            }

            $job->forceFill([
                'status' => $failure === null ? PrintJobStatus::Completed : PrintJobStatus::Failed,
                'failure_reason' => $failure?->value,
                'confirmed_at' => now(),
            ])->save();

            if ($failure !== null) {
                $order->forceFill(['status' => PrintOrderStatus::Failed])->save();
                $this->audit->record('order.printing_failed', $operator, $order->shop, $order, ['reason' => $failure->value]);

                return;
            }

            $order->forceFill(['status' => PrintOrderStatus::Completed, 'completed_at' => now()])->save();

            // Only later deadlines move. One that is already sooner stays.
            $deadline = PrivacySetting::current()->printedDeadline(now());
            $order->files()->where('expires_at', '>', $deadline)->update(['expires_at' => $deadline]);
            EraseDocument::atDeadline($order->files()->where('status', PrintFileStatus::Stored)->get(), $deadline);

            $this->audit->record('order.printed', $operator, $order->shop, $order);
        }, attempts: 3);
    }
}
