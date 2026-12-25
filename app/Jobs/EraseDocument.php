<?php

namespace App\Jobs;

use App\Documents\DocumentEraser;
use App\Enums\DeletionTrigger;
use App\Enums\PrintOrderStatus;
use App\Models\PrintFile;
use App\Models\Shop;
use App\Tenancy\ShopContext;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/** Deletes one document. It carries ids only, so nothing private reaches Redis. */
class EraseDocument implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $tries = 5;

    /** @var list<int> */
    public array $backoff = [5, 15, 30, 60];

    /** Frees the lock if a worker dies, so the next sweep can queue the file again. */
    public int $uniqueFor = 180;

    public function __construct(public readonly int $fileId) {}

    public function uniqueId(): string
    {
        return (string) $this->fileId;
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
