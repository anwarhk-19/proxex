<?php

namespace App\Jobs;

use App\Documents\DocumentEraser;
use App\Enums\DeletionTrigger;
use App\Enums\PrintOrderStatus;
use App\Models\PrintFile;
use App\Models\Shop;
use App\Tenancy\ShopContext;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/** Deletes one document. It carries ids only, so nothing private reaches the queue. */
class EraseDocument implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    /** Its own queue, so a pile of emails never delays a deletion. */
    public const QUEUE = 'deletions';

    public int $tries = 5;

    /** @var list<int> */
    public array $backoff = [5, 15, 30, 60];

    /** Frees the lock if a worker dies, so the next sweep can queue the file again. */
    public int $uniqueFor = 180;

    /** @param int|null $deadline set when this job waits for a deadline */
    public function __construct(public readonly int $fileId, public readonly ?int $deadline = null)
    {
        $this->onQueue(self::QUEUE);
    }

    /**
     * Runs at the given time, normally the deadline itself. The job checks the deadline again, so an old
     * one that is still waiting after the deadline moved does no harm.
     *
     * A queue that is down must not stop a customer or a shop: the sweep finds the file.
     *
     * @param  iterable<PrintFile>  $files
     */
    public static function atDeadline(iterable $files, CarbonImmutable $deadline): void
    {
        foreach ($files as $file) {
            $id = $file->id;
            DB::afterCommit(function () use ($id, $deadline): void {
                try {
                    dispatch(new self($id, $deadline->getTimestamp()))->delay($deadline);
                } catch (Throwable $e) {
                    self::couldNotQueue($e);
                }
            });
        }
    }

    public static function couldNotQueue(Throwable $e): void
    {
        Log::error('A deletion could not be queued. The scheduler will do it instead.', ['error' => class_basename($e)]);
    }

    public function uniqueId(): string
    {
        return "{$this->fileId}@{$this->deadline}";
    }

    public function handle(ShopContext $context, DocumentEraser $eraser): void
    {
        $file = $context->runPlatformWide(fn () => PrintFile::query()->find($this->fileId));
        $shop = $file === null ? null : Shop::withTrashed()->find($file->shop_id);

        // Checked again here: only the deadline or an unfinished deletion may remove a file.
        if ($file === null || $shop === null || ! $file->isDueForDeletion()) {
            return;
        }

        $done = $context->runFor($shop, function () use ($eraser, $file): bool {
            $printed = $file->order?->status === PrintOrderStatus::Completed;

            return $eraser->erase($file, $printed ? DeletionTrigger::RetentionAfterPrint : DeletionTrigger::UnprintedExpiry);
        });

        if (! $done && $this->attempts() < $this->tries) {
            $this->release($this->backoff[$this->attempts() - 1]);
        }
    }
}
