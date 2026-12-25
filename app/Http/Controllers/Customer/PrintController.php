<?php

namespace App\Http\Controllers\Customer;

use App\Actions\SubmitOrder;
use App\Ads\AdPicker;
use App\Documents\DocumentEraser;
use App\Enums\DeletionTrigger;
use App\Enums\PrintFileStatus;
use App\Enums\PrintOrderStatus;
use App\Jobs\EraseDocument;
use App\Models\PrintFile;
use App\Models\PrintOrder;
use App\Models\PrintSession;
use App\Models\PrivacySetting;
use App\Models\Shop;
use App\Ordering\CustomerSessions;
use App\Support\OrderData;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/** The customer's page: their files, print options and order status. */
class PrintController
{
    public function __construct(private readonly AdPicker $ads) {}

    public function show(PrintSession $printSession): Response
    {
        $shop = $this->shop($printSession);
        $policy = PrivacySetting::current();
        $orders = PrintOrder::query()->where('print_session_id', $printSession->id)
            ->with(['items' => fn ($query) => $query->orderBy('position'), 'items.file'])
            ->latest('id')->get();
        $draft = $orders->firstWhere('status', PrintOrderStatus::Uploaded);

        return Inertia::render('Customer/Print', [
            'sessionId' => $printSession->public_id,
            'card' => $shop->only(['name', 'phone', 'address']),
            'isOpen' => $shop->accepts_files,
            'retention' => ['afterPrint' => $policy->after_print_minutes->value, 'unprinted' => $policy->unprinted_minutes->value],
            'limits' => [
                'fileBytes' => min((int) config('proxex.uploads.max_file_bytes'), (int) UploadedFile::getMaxFilesize()),
                'files' => (int) config('proxex.uploads.max_files_per_order'),
                'copies' => (int) config('proxex.max_copies'),
            ],
            'ad' => fn () => $this->ads->pick(),
            'draft' => $draft === null ? null : OrderData::present($draft),
            'orders' => $orders->where('status', '!=', PrintOrderStatus::Uploaded)->values()->map(fn (PrintOrder $order) => OrderData::present($order)),
        ]);
    }

    public function submit(PrintSession $printSession, SubmitOrder $submit): RedirectResponse
    {
        if (! $this->shop($printSession)->accepts_files) {
            throw ValidationException::withMessages(['order' => 'This shop has stopped taking files. Please ask at the counter.']);
        }

        $submit->handle($printSession);

        return back();
    }

    /** Deletes everything and ends the session on this device. */
    public function leave(PrintSession $printSession, DocumentEraser $eraser, CustomerSessions $sessions): RedirectResponse
    {
        $printSession->files()->where('status', '!=', PrintFileStatus::Deleted)->get()
            ->reject(fn (PrintFile $file) => $eraser->erase($file, DeletionTrigger::CustomerRequest))
            ->each(fn (PrintFile $file) => EraseDocument::atDeadline([$file], now()->addSeconds(5)));

        return redirect()->route('customer.left')->withCookie($sessions->close($printSession));
    }

    private function shop(PrintSession $session): Shop
    {
        /** @var Shop */
        return $session->shop;
    }
}
