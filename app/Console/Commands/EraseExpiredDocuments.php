<?php

namespace App\Console\Commands;

use App\Enums\PrintFileStatus;
use App\Enums\PrintSessionStatus;
use App\Jobs\EraseDocument;
use App\Models\PrintFile;
use App\Models\PrintSession;
use App\Tenancy\ShopContext;
use Illuminate\Console\Command;

/** Runs every minute. Finds files past their deadline, and deletions that did not finish. */
class EraseExpiredDocuments extends Command
{
    protected $signature = 'proxex:erase-expired';

    protected $description = 'Queue the deletion of documents that are past their deadline';

    public function handle(ShopContext $context): int
    {
        $count = $context->runPlatformWide(function (): int {
            PrintSession::query()->where('status', PrintSessionStatus::Active)->where('expires_at', '<=', now())
                ->toBase()->update(['status' => PrintSessionStatus::Expired->value, 'ended_at' => now()]);

            $count = 0;
            PrintFile::query()
                ->where('status', '!=', PrintFileStatus::Deleted)
                ->where(fn ($query) => $query->where('expires_at', '<=', now())->orWhere('status', '!=', PrintFileStatus::Stored))
                ->select('id')
                ->eachById(function (PrintFile $file) use (&$count): void {
                    EraseDocument::dispatch($file->id);
                    $count++;
                });

            return $count;
        });

        $this->info("Queued {$count}.");

        return self::SUCCESS;
    }
}
