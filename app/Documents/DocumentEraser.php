<?php

namespace App\Documents;

use App\Enums\DeletionStatus;
use App\Enums\DeletionTrigger;
use App\Enums\PrintFileStatus;
use App\Events\OrderChanged;
use App\Models\DeletionLog;
use App\Models\PrintFile;
use App\Models\PrintOrder;
use App\Ordering\OrderFiles;
use Closure;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * The one way a document is deleted, whoever or whatever asked for it.
 *
 *  1. Access is revoked and committed first, so nothing can read the file while it is removed.
 *  2. The directory is deleted and the disk is asked again to confirm it is gone.
 *  3. Only then are the name and keys erased and the deletion recorded as verified.
 *
 * Every step can be repeated. If step 2 fails, the file stays unreadable and
 * EraseExpiredDocuments tries again. Requires the shop's context.
 */
class DocumentEraser
{
    public function __construct(
        private readonly DocumentVault $vault,
        private readonly OrderFiles $orderFiles,
    ) {}

    /** True once the deletion is verified, false when it will be retried. */
    public function erase(PrintFile $file, DeletionTrigger $trigger): bool
    {
        $file = $this->revoke($file, $trigger);

        if ($file->status === PrintFileStatus::Deleted) {
            return true;
        }

        try {
            $removed = $file->storage_key === null ? 0 : $this->vault->destroy($file->storage_key);

            if ($file->storage_key !== null && $this->vault->exists($file->storage_key)) {
                return $this->fail($file, 'still_present');
            }
        } catch (Throwable $e) {
            // The class name only: messages from the disk contain storage paths.
            return $this->fail($file, class_basename($e));
        }

        $this->settle($file, function (PrintFile $file, DeletionLog $log) use ($removed): void {
            $file->forceFill([
                'status' => PrintFileStatus::Deleted,
                'purged_at' => now(),
                'original_name' => null,
                'storage_key' => null,
                'encryption_key' => null,
            ])->save();
            $log->forceFill([
                'status' => DeletionStatus::Verified,
                'verified_at' => now(),
                'objects_deleted' => $log->objects_deleted + $removed,
                'error_code' => null,
            ])->save();
        });

        return true;
    }

    private function revoke(PrintFile $file, DeletionTrigger $trigger): PrintFile
    {
        return DB::transaction(function () use ($file, $trigger): PrintFile {
            $file = PrintFile::query()->lockForUpdate()->findOrFail($file->id);

            if ($file->status === PrintFileStatus::Deleted) {
                return $file;
            }

            $log = DeletionLog::query()->where('file_public_id', $file->public_id)->first();

            if ($log === null) {
                $log = new DeletionLog;
                $log->forceFill([
                    'shop_id' => $file->shop_id,
                    'file_public_id' => $file->public_id,
                    'order_reference' => $file->order?->reference,
                    'trigger' => $trigger,
                    'due_at' => $trigger === DeletionTrigger::CustomerRequest ? now() : $file->expires_at,
                    'attempts' => 0,
                    'objects_deleted' => 0,
                ]);
                $this->orderFiles->withdraw($file, $trigger);
            }

            $log->forceFill([
                'status' => DeletionStatus::Processing,
                'attempts' => $log->attempts + 1,
                'last_attempt_at' => now(),
            ])->save();

            $file->forceFill([
                'status' => PrintFileStatus::Deleting,
                'access_revoked_at' => $file->access_revoked_at ?? now(),
            ])->save();

            return $file;
        }, attempts: 3);
    }

    private function fail(PrintFile $file, string $code): bool
    {
        $isRecorded = $this->settle($file, function (PrintFile $file, DeletionLog $log) use ($code): void {
            $file->forceFill(['status' => PrintFileStatus::DeletionFailed])->save();
            $log->forceFill(['status' => DeletionStatus::Failed, 'error_code' => $code])->save();
        });

        if (! $isRecorded) {
            return true;
        }

        Log::error('A document could not be deleted. Access is revoked and deletion will be retried.', [
            'file' => $file->public_id,
            'code' => $code,
        ]);

        return false;
    }

    /**
     * Records how an attempt ended. Two attempts can run at once, for example the
     * customer's and the deadline's. Once one is verified, the other changes nothing.
     *
     * @param  Closure(PrintFile, DeletionLog): void  $record
     */
    private function settle(PrintFile $file, Closure $record): bool
    {
        return DB::transaction(function () use ($file, $record): bool {
            $file = PrintFile::query()->lockForUpdate()->findOrFail($file->id);

            if ($file->status === PrintFileStatus::Deleted) {
                return false;
            }

            $record($file, DeletionLog::query()->where('file_public_id', $file->public_id)->firstOrFail());
            $this->announce($file);

            return true;
        }, attempts: 3);
    }

    /** Open pages show whether the file is really gone. */
    private function announce(PrintFile $file): void
    {
        $order = $file->print_order_id === null ? null : PrintOrder::query()->find($file->print_order_id);

        if ($order !== null) {
            OrderChanged::announce($order);
        }
    }
}
