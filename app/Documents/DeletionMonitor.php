<?php

namespace App\Documents;

use App\Enums\DeletionStatus;
use App\Enums\PrintFileStatus;
use App\Enums\UserRole;
use App\Enums\UserStatus;
use App\Models\DeletionHealth;
use App\Models\DeletionLog;
use App\Models\PrintFile;
use App\Models\User;
use App\Notifications\DeletionProblem;
use App\Tenancy\ShopContext;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use Throwable;

/** Notices when documents are not being deleted, and tells the Master Admins. */
class DeletionMonitor
{
    /** One failure is retried within seconds. This many in a row needs a person. */
    public const FAILURES_BEFORE_ALERT = 3;

    private const LATE_AFTER_MINUTES = 5;

    private const SILENT_AFTER_MINUTES = 5;

    private const REPEAT_ALERT_AFTER_MINUTES = 60;

    public function __construct(private readonly ShopContext $context) {}

    /**
     * Files that should be gone and are not. Run platform wide.
     *
     * @return Builder<PrintFile>
     */
    public function troubled(): Builder
    {
        $late = now()->subMinutes(self::LATE_AFTER_MINUTES);

        return PrintFile::query()->where('status', '!=', PrintFileStatus::Deleted)
            ->where(fn (Builder $query) => $query
                ->where('expires_at', '<=', $late)
                ->orWhere('access_revoked_at', '<=', $late)
                ->orWhereIn('public_id', DeletionLog::query()->select('file_public_id')
                    ->where('status', DeletionStatus::Failed)
                    ->where('attempts', '>=', self::FAILURES_BEFORE_ALERT)));
    }

    public function troubledCount(): int
    {
        return $this->context->runPlatformWide(fn (): int => $this->troubled()->count());
    }

    /** False when the scheduler has stopped, which is also when no alert can be sent from here. */
    public function isSweeping(): bool
    {
        return DeletionHealth::current()->swept_at?->isAfter(now()->subMinutes(self::SILENT_AFTER_MINUTES)) ?? false;
    }

    public function queueIsStalled(): bool
    {
        return DeletionHealth::current()->queue_stalled_at?->isAfter(now()->subMinutes(10)) ?? false;
    }

    public function isHealthy(): bool
    {
        return $this->isSweeping() && ! $this->queueIsStalled() && $this->troubledCount() === 0;
    }

    /** Emails every Master Admin, and again each hour until the problem is solved. */
    public function alert(): void
    {
        $count = $this->troubledCount();
        $stalled = $this->queueIsStalled();
        $health = DeletionHealth::current();

        if ($count === 0 && ! $stalled) {
            if ($health->alerted_at !== null) {
                DeletionHealth::note(['alerted_at' => null]);
            }

            return;
        }

        if ($health->alerted_at?->isAfter(now()->subMinutes(self::REPEAT_ALERT_AFTER_MINUTES))) {
            return;
        }

        $admins = User::query()->where('role', UserRole::MasterAdmin)->where('status', UserStatus::Active)->get();

        try {
            // Not through the queue, which may be what is broken.
            Notification::sendNow($admins, new DeletionProblem($count, $stalled));
        } catch (Throwable $e) {
            Log::critical('The alert about failed deletions could not be sent.', ['error' => class_basename($e)]);

            return;
        }

        DeletionHealth::note(['alerted_at' => now()]);
        $this->context->runPlatformWide(fn () => DeletionLog::query()->whereNull('alerted_at')
            // Fetched first: MySQL cannot read a table in the query that updates it.
            ->whereIn('file_public_id', $this->troubled()->pluck('public_id'))->update(['alerted_at' => now()]));
    }
}
