<?php

namespace App\Console\Commands;

use App\Documents\DeletionMonitor;
use App\Enums\PrintFileStatus;
use App\Enums\PrintSessionStatus;
use App\Jobs\EraseDocument;
use App\Models\DeletionHealth;
use App\Models\DeletionLog;
use App\Models\PrintFile;
use App\Models\PrintSession;
use App\Tenancy\ShopContext;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Runs every minute as the safety net. Every file has a job waiting for its
 * deadline, but jobs can be lost. This finds what they missed, retries what
 * failed, and deletes files itself when the queue does not.
 */
class EraseExpiredDocuments extends Command
{
    /** How long the queue gets before the scheduler does the work. */
    private const QUEUE_GETS_MINUTES = 2;

    /** Leaves room before the next run starts. */
    private const WORK_FOR_SECONDS = 40;

    protected $signature = 'proxex:erase-expired';

    protected $description = 'Delete documents that are past their deadline';

    public function handle(ShopContext $context, DeletionMonitor $monitor): int
    {
        $context->runPlatformWide(fn () => PrintSession::query()->where('status', PrintSessionStatus::Active)->where('expires_at', '<=', now())
            ->toBase()->update(['status' => PrintSessionStatus::Expired->value, 'ended_at' => now()]));

        $patience = now()->subMinutes(self::QUEUE_GETS_MINUTES);
        $stopAt = now()->addSeconds(self::WORK_FOR_SECONDS);
        $due = $context->runPlatformWide(fn () => PrintFile::query()
            ->where('status', '!=', PrintFileStatus::Deleted)
            ->where(fn ($query) => $query->where('expires_at', '<=', now())->orWhere('status', '!=', PrintFileStatus::Stored))
            ->orderBy('expires_at')->get(['id', 'public_id', 'expires_at', 'access_revoked_at']));
        $attempted = $context->runPlatformWide(fn () => DeletionLog::query()->whereIn('file_public_id', $due->pluck('public_id'))
            ->pluck('file_public_id')->flip());

        foreach ($due as $file) {
            $isLate = ($file->access_revoked_at ?? $file->expires_at)->isBefore($patience);

            try {
                if (! $isLate || now()->isAfter($stopAt)) {
                    EraseDocument::dispatch($file->id);

                    continue;
                }

                // Nobody even tried, so no worker is running.
                if (! $attempted->has($file->public_id)) {
                    DeletionHealth::note(['queue_stalled_at' => now()]);
                }

                EraseDocument::dispatchSync($file->id);
            } catch (Throwable $e) {
                // One file must not stop the others. The class name only: messages can contain paths.
                Log::error('A document was skipped by the deletion sweep.', ['file' => $file->public_id, 'error' => class_basename($e)]);
            }
        }

        DeletionHealth::note(['swept_at' => now()]);
        $monitor->alert();
        $this->info("Handled {$due->count()}.");

        return self::SUCCESS;
    }
}
