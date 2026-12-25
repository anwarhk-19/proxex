<?php

namespace App\Http\Controllers\Customer;

use App\Actions\SubmitOrder;
use App\Documents\DocumentEraser;
use App\Enums\DeletionTrigger;
use App\Enums\PrintFileStatus;
use App\Enums\PrintOrderStatus;
use App\Models\PrintFile;
use App\Models\PrintOrder;
use App\Models\PrintOrderItem;
use App\Models\PrintPrice;
use App\Models\PrintSession;
use App\Models\PrintSetting;
use App\Models\PrivacySetting;
use App\Models\Shop;
use App\Ordering\CustomerSessions;
use App\Ordering\ShopAvailability;
use App\Support\ShopData;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/** The customer's page: their files, print options, price and order status. */
class PrintController
{
    public function __construct(private readonly ShopAvailability $availability) {}

    public function show(PrintSession $printSession): Response
    {
        $shop = $this->shop($printSession);
        $settings = PrintSetting::query()->firstOrFail();
        $policy = PrivacySetting::current();
        $orders = PrintOrder::query()->where('print_session_id', $printSession->id)
            ->with(['items' => fn ($query) => $query->orderBy('position'), 'items.file'])
            ->latest('id')->get();
        $draft = $orders->firstWhere('status', PrintOrderStatus::Uploaded);

        return Inertia::render('Customer/Print', [
            'sessionId' => $printSession->public_id,
            'sessionReference' => $printSession->reference,
            'card' => ShopData::publicCard($shop),
            'branch' => $printSession->branch?->name,
            'message' => $settings->customer_message,
            'isOpen' => $this->availability->isOpen($shop, $printSession->branch_id),
            'currency' => $shop->currency,
            'retention' => ['afterPrint' => $policy->after_print_minutes->value, 'unprinted' => $policy->unprinted_minutes->value],
            'limits' => [
                'fileBytes' => min((int) config('proxex.uploads.max_file_bytes'), (int) UploadedFile::getMaxFilesize()),
                'files' => (int) config('proxex.uploads.max_files_per_order'),
                'copies' => $settings->max_copies,
            ],
            'choices' => PrintPrice::query()->where('is_available', true)->orderBy('id')->get()->map(fn (PrintPrice $price) => [
                'paper_size' => $price->paper_size->value,
                'color_mode' => $price->color_mode->value,
                'sides' => $price->sides->value,
                'price' => $price->price_per_page_minor,
            ]),
            'draft' => $draft === null ? null : $this->present($draft),
            'orders' => $orders->where('status', '!=', PrintOrderStatus::Uploaded)->values()->map($this->present(...)),
        ]);
    }

    public function submit(Request $request, PrintSession $printSession, SubmitOrder $submit): RedirectResponse
    {
        $total = (int) $request->validate(['total' => ['required', 'integer', 'min:0']])['total'];

        if (! $this->availability->isOpen($this->shop($printSession), $printSession->branch_id)) {
            throw ValidationException::withMessages(['order' => 'This shop has stopped taking orders. Please ask at the counter.']);
        }

        $order = $submit->handle($printSession, $total);

        return back()->with('notice', "Order {$order->reference} sent.");
    }

    /** Deletes everything and ends the session on this device. */
    public function leave(PrintSession $printSession, DocumentEraser $eraser, CustomerSessions $sessions): RedirectResponse
    {
        $printSession->files()->where('status', '!=', PrintFileStatus::Deleted)->get()
            ->each(fn (PrintFile $file) => $eraser->erase($file, DeletionTrigger::CustomerRequest));

        return redirect()->route('customer.left')->withCookie($sessions->close($printSession));
    }

    /** @return array<string, mixed> */
    private function present(PrintOrder $order): array
    {
        $files = $order->items->map->file->filter(fn (?PrintFile $file) => $file?->isAccessible());

        return [
            'reference' => $order->reference,
            'status' => $order->status->value,
            'subtotal' => $order->subtotal_minor,
            'fee' => $order->service_fee_minor,
            'tax' => $order->tax_minor,
            'total' => $order->total_minor,
            'deadline' => $files->min('expires_at')?->toIso8601String(),
            'items' => $order->items->map(function (PrintOrderItem $item): array {
                $file = $item->file?->isAccessible() ? $item->file : null;

                return [
                    'key' => $item->public_id,
                    // Null once the file is deleted or past its deadline.
                    'fileId' => $file?->public_id,
                    'name' => $file?->original_name,
                    'format' => $item->format->value,
                    'pageCount' => $item->page_count,
                    'expiresAt' => $file?->expires_at->toIso8601String(),
                    'amount' => $item->amount_minor,
                    'options' => [
                        'paper_size' => $item->paper_size->value,
                        'color_mode' => $item->color_mode->value,
                        'orientation' => $item->orientation->value,
                        'sides' => $item->sides->value,
                        'copies' => $item->copies,
                        'page_selection' => $item->page_selection,
                    ],
                ];
            }),
        ];
    }

    private function shop(PrintSession $session): Shop
    {
        /** @var Shop */
        return $session->shop;
    }
}
