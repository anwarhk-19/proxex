<?php

namespace App\Console\Commands;

use App\Documents\DocumentVault;
use App\Models\DeletionHealth;
use App\Models\PrintFile;
use App\Support\AuditLogger;
use App\Tenancy\ShopContext;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Checks the disk against the database, without trusting any deletion record.
 *
 * Every document's row exists before its file does, and loses its storage key
 * only once the file is gone. So anything on the disk without a row is a
 * leftover, for example after a database was restored, and nobody could open it.
 */
class VerifyDeletions extends Command
{
    protected $signature = 'proxex:verify-deletions';

    protected $description = 'Find and remove documents on the disk that the database does not know';

    public function handle(ShopContext $context, DocumentVault $vault, AuditLogger $audit): int
    {
        $removed = 0;
        $failed = 0;

        foreach (array_chunk($vault->storageKeys(), 500) as $keys) {
            $known = $context->runPlatformWide(fn () => PrintFile::query()->whereIn('storage_key', $keys)->pluck('storage_key')->all());

            foreach (array_diff($keys, $known) as $key) {
                try {
                    $vault->destroy($key);
                    $vault->exists($key) ? $failed++ : $removed++;
                } catch (Throwable) {
                    $failed++;
                }
            }
        }

        if ($removed > 0) {
            DeletionHealth::query()->whereKey(1)->increment('leftovers_removed', $removed);
            $audit->record('deletion.leftovers_removed', details: ['count' => $removed]);
        }

        if ($failed > 0) {
            Log::error('Leftover documents could not be removed. They cannot be opened.', ['count' => $failed]);

            return self::FAILURE;
        }

        DeletionHealth::note(['checked_at' => now()]);
        $this->info("Removed {$removed} leftovers.");

        return self::SUCCESS;
    }
}
