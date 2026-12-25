<?php

namespace App\Actions;

use App\Documents\DocumentEraser;
use App\Documents\DocumentInspector;
use App\Documents\DocumentVault;
use App\Documents\RejectedDocument;
use App\Enums\DeletionTrigger;
use App\Enums\Orientation;
use App\Enums\PaperSize;
use App\Enums\PrintFileStatus;
use App\Enums\PrintOrderStatus;
use App\Enums\Sides;
use App\Jobs\EraseDocument;
use App\Models\PrintFile;
use App\Models\PrintOrder;
use App\Models\PrintOrderItem;
use App\Models\PrintPrice;
use App\Models\PrintSession;
use App\Models\PrivacySetting;
use App\Models\Shop;
use App\Ordering\CustomerSessions;
use App\Ordering\PriceCalculator;
use App\Tenancy\ShopContext;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Throwable;

/** Checks an upload, encrypts it, and adds it to the customer's draft order. */
class AddDocument
{
    public function __construct(
        private readonly DocumentInspector $inspector,
        private readonly DocumentVault $vault,
        private readonly DocumentEraser $eraser,
        private readonly PriceCalculator $prices,
        private readonly CustomerSessions $sessions,
        private readonly ShopContext $context,
    ) {}

    public function handle(Shop $shop, PrintSession $session, UploadedFile $upload): PrintFile
    {
        // A customer must stay able to delete a file for as long as it can exist.
        $sessionEnds = ($session->created_at ?? now())->addMinutes((int) config('proxex.session.max_minutes'));

        if (PrivacySetting::current()->unprintedDeadline(now())->isAfter($sessionEnds)) {
            throw new RejectedDocument('This session is about to end. Scan the shop’s QR code again to start a new one.');
        }

        $document = $this->inspector->inspect($upload);

        try {
            // The row comes first. If the server stops halfway, a file on disk always has
            // a row with a deadline, so the deletion engine finds it.
            $file = DB::transaction(function () use ($shop, $session, $upload, $document): PrintFile {
                $session = PrintSession::query()->lockForUpdate()->findOrFail($session->id);
                $order = $this->draft($shop, $session);
                $this->ensureThereIsRoom($order, $document->sizeBytes);

                $file = new PrintFile;
                $file->forceFill([
                    'shop_id' => $shop->id,
                    'print_session_id' => $session->id,
                    'print_order_id' => $order->id,
                    'original_name' => $this->displayName($upload->getClientOriginalName()),
                    'storage_key' => $this->vault->newStorageKey(),
                    'encryption_key' => $this->vault->newEncryptionKey(),
                    'format' => $document->format,
                    'size_bytes' => $document->sizeBytes,
                    'page_count' => $document->pageCount,
                    'status' => PrintFileStatus::Stored,
                    'expires_at' => PrivacySetting::current()->unprintedDeadline(now()),
                ])->save();

                $this->addItem($order, $file, $document->orientation);
                $this->sessions->touch($session);

                return $file;
            }, attempts: 3);

            try {
                $this->vault->store((string) $file->storage_key, (string) $file->encryption_key, $document->contents);

                // Deleted while it was being written, for example from another tab. That
                // deletion found nothing on disk yet, so finish the job here.
                if ($file->newQuery()->whereKey($file->id)->where('status', PrintFileStatus::Stored)->doesntExist()) {
                    $this->vault->destroy((string) $file->storage_key);

                    throw new RejectedDocument('This file was deleted before it finished uploading.');
                }
            } catch (Throwable $e) {
                $this->eraser->erase($file, DeletionTrigger::SessionEnded);

                throw $e;
            }

            EraseDocument::atDeadline([$file], $file->expires_at);

            return $file;
        } finally {
            fclose($document->contents);
        }
    }

    private function draft(Shop $shop, PrintSession $session): PrintOrder
    {
        $order = PrintOrder::query()->where('print_session_id', $session->id)
            ->where('status', PrintOrderStatus::Uploaded)->lockForUpdate()->first();

        if ($order === null) {
            $order = new PrintOrder;
            $order->forceFill([
                'shop_id' => $shop->id,
                'branch_id' => $session->branch_id,
                'print_session_id' => $session->id,
                'session_reference' => $session->reference,
                'status' => PrintOrderStatus::Uploaded,
                'currency' => $shop->currency,
            ])->save();
        }

        return $order;
    }

    private function ensureThereIsRoom(PrintOrder $order, int $bytes): void
    {
        $limits = config('proxex.uploads');
        $current = PrintFile::query()->where('print_order_id', $order->id)->where('status', PrintFileStatus::Stored);

        if ((clone $current)->count() >= $limits['max_files_per_order']) {
            throw new RejectedDocument("An order can have up to {$limits['max_files_per_order']} files.");
        }

        if ((int) $current->sum('size_bytes') + $bytes > $limits['max_order_bytes']) {
            throw new RejectedDocument('This order would go over the total upload size. Send the rest as a second order.');
        }

        $stored = $this->context->runPlatformWide(fn () => (int) PrintFile::query()->where('status', '!=', PrintFileStatus::Deleted)->sum('size_bytes'));

        if ($stored + $bytes > $limits['max_store_bytes']) {
            throw new RejectedDocument('Uploading is very busy right now. Try again in a few minutes.');
        }
    }

    private function addItem(PrintOrder $order, PrintFile $file, Orientation $orientation): void
    {
        // Start from the simplest thing the shop offers.
        $price = PrintPrice::query()->where('is_available', true)
            ->orderByRaw('paper_size = ? desc', [PaperSize::A4->value])
            ->orderByRaw('sides = ? desc', [Sides::Single->value])
            ->orderBy('price_per_page_minor')
            ->first() ?? throw new RejectedDocument('This shop is not taking orders right now.');

        $item = new PrintOrderItem;
        $item->forceFill([
            'shop_id' => $order->shop_id,
            'print_order_id' => $order->id,
            'print_file_id' => $file->id,
            'position' => (int) $order->items()->max('position') + 1,
            'format' => $file->format,
            'page_count' => $file->page_count,
            'pages_to_print' => $file->page_count,
            'copies' => 1,
            'paper_size' => $price->paper_size,
            'color_mode' => $price->color_mode,
            'sides' => $price->sides,
            'orientation' => $orientation,
        ]);
        $this->prices->priceItem($item);
        $item->save();
        $this->prices->updateTotals($order);
    }

    /** For display only. It is never used as a path. */
    private function displayName(string $name): string
    {
        $name = preg_replace('/[\p{C}\/\\\\]+/u', ' ', $name) ?? '';

        return Str::limit(trim($name), 150, '') ?: 'Document';
    }
}
