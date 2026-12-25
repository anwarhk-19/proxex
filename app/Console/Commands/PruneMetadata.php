<?php

namespace App\Console\Commands;

use App\Enums\PrintFileStatus;
use App\Models\PrintFile;
use App\Models\PrintOrder;
use App\Models\PrintOrderItem;
use App\Models\PrintSession;
use App\Tenancy\ShopContext;
use Illuminate\Console\Command;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Removes what is left of a visit a day later: the blanked rows of deleted files,
 * and the customer's session. Orders and proof of deletion stay.
 */
class PruneMetadata extends Command
{
    private const KEEP_HOURS = 24;

    protected $signature = 'proxex:prune-metadata';

    protected $description = 'Remove the metadata of deleted documents and ended customer sessions';

    public function handle(ShopContext $context): int
    {
        $before = now()->subHours(self::KEEP_HOURS);

        $context->runPlatformWide(function () use ($before): void {
            PrintFile::query()->where('status', PrintFileStatus::Deleted)->where('purged_at', '<', $before)->select('id')
                ->chunkById(500, fn (Collection $files) => DB::transaction(function () use ($files): void {
                    PrintOrderItem::query()->whereIn('print_file_id', $files->pluck('id'))->update(['print_file_id' => null]);
                    PrintFile::query()->whereIn('id', $files->pluck('id'))->delete();
                }));

            PrintSession::query()->where('expires_at', '<', $before)->whereDoesntHave('files')->select('id')
                ->chunkById(500, fn (Collection $sessions) => DB::transaction(function () use ($sessions): void {
                    PrintOrder::query()->whereIn('print_session_id', $sessions->pluck('id'))->update(['print_session_id' => null]);
                    PrintSession::query()->whereIn('id', $sessions->pluck('id'))->delete();
                }));
        });

        return self::SUCCESS;
    }
}
