<?php

namespace App\Http\Controllers\Customer;

use App\Actions\AddDocument;
use App\Documents\DocumentEraser;
use App\Documents\DocumentResponse;
use App\Documents\RejectedDocument;
use App\Enums\ColorMode;
use App\Enums\DeletionTrigger;
use App\Enums\Orientation;
use App\Enums\PaperSize;
use App\Enums\PrintOrderStatus;
use App\Enums\Sides;
use App\Jobs\EraseDocument;
use App\Models\PrintFile;
use App\Models\PrintOrder;
use App\Models\PrintOrderItem;
use App\Models\PrintSession;
use App\Models\PrintSetting;
use App\Models\Shop;
use App\Ordering\PageSelection;
use App\Ordering\PriceCalculator;
use App\Ordering\ShopAvailability;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\URL;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** A customer's own files. EnterPrintSession has already proved whose they are. */
class FileController
{
    public function store(Request $request, PrintSession $printSession, AddDocument $add, ShopAvailability $availability): Response
    {
        $maxKilobytes = intdiv((int) config('proxex.uploads.max_file_bytes'), 1024);
        $tooLarge = 'This file is too large. The limit is '.intdiv($maxKilobytes, 1024).' MB.';
        $request->validate(
            ['file' => ['required', 'file', "max:{$maxKilobytes}"]],
            ['file.max' => $tooLarge, 'file.uploaded' => $tooLarge],
        );
        /** @var UploadedFile $upload */
        $upload = $request->file('file');
        /** @var Shop $shop */
        $shop = $printSession->shop;

        if (! $availability->isOpen($shop, $printSession->branch_id)) {
            throw ValidationException::withMessages(['file' => 'This shop is not taking orders right now.']);
        }

        try {
            $add->handle($shop, $printSession, $upload);
        } catch (RejectedDocument $e) {
            throw ValidationException::withMessages(['file' => $e->getMessage()]);
        }

        return response()->noContent();
    }

    public function update(Request $request, PrintSession $printSession, PrintFile $file, PriceCalculator $prices): Response
    {
        abort_unless($file->isAccessible(), 410);
        $maxCopies = PrintSetting::query()->firstOrFail()->max_copies;
        $data = $request->validate([
            'paper_size' => ['required', Rule::enum(PaperSize::class)],
            'color_mode' => ['required', Rule::enum(ColorMode::class)],
            'orientation' => ['required', Rule::enum(Orientation::class)],
            'sides' => ['required', Rule::enum(Sides::class)],
            'copies' => ['required', 'integer', 'min:1', "max:{$maxCopies}"],
            'page_selection' => ['nullable', 'string', 'max:200'],
        ], ['copies.max' => "This shop prints up to {$maxCopies} copies per file."]);

        try {
            $pages = PageSelection::parse($data['page_selection'] ?? null, $file->page_count);
        } catch (InvalidArgumentException $e) {
            throw ValidationException::withMessages(['page_selection' => $e->getMessage()]);
        }

        DB::transaction(function () use ($file, $data, $pages, $prices): void {
            $order = PrintOrder::query()->lockForUpdate()->findOrFail($file->print_order_id);
            abort_if($order->status !== PrintOrderStatus::Uploaded, 409);

            $item = PrintOrderItem::query()->where('print_file_id', $file->id)->firstOrFail();
            $item->fill([...$data, 'page_selection' => $pages->toText()]);
            $item->pages_to_print = $pages->count();
            $prices->priceItem($item);
            $item->save();
            $prices->updateTotals($order);
        });

        return response()->noContent();
    }

    public function destroy(PrintSession $printSession, PrintFile $file, DocumentEraser $eraser): RedirectResponse
    {
        $printingStarted = $file->order?->status === PrintOrderStatus::Printing;
        $erased = $eraser->erase($file, DeletionTrigger::CustomerRequest);

        if (! $erased) {
            EraseDocument::atDeadline([$file], now()->addSeconds(5));
        }

        return back()->with('notice', match (true) {
            $printingStarted => 'File deleted. Printing had already started, so ask the shop for any paper copies.',
            $erased => 'File deleted.',
            default => 'Nobody can open this file any more. Removing it is taking longer than usual and will be retried.',
        });
    }

    /** Hands out an address that works for two minutes, and only in this browser. */
    public function preview(PrintSession $printSession, PrintFile $file): JsonResponse
    {
        abort_unless($file->isAccessible(), 410);

        return response()->json(['url' => URL::temporarySignedRoute(
            'customer.files.content',
            now()->addMinutes(2),
            ['printSession' => $printSession, 'file' => $file],
            absolute: false,
        )]);
    }

    public function content(PrintSession $printSession, PrintFile $file, DocumentResponse $response): StreamedResponse
    {
        // The signature alone is never enough: a deleted or expired file is refused at once.
        abort_unless($file->isAccessible(), 410);

        return $response->for($file);
    }
}
