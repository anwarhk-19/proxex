<?php

namespace App\Http\Controllers\Shop;

use App\Access\ShopMembership;
use App\Actions\RecordPrintResult;
use App\Actions\StartPrinting;
use App\Documents\DocumentResponse;
use App\Enums\PrintFailure;
use App\Enums\PrintFileStatus;
use App\Enums\PrintOrderStatus;
use App\Models\PrintFile;
use App\Models\PrintJob;
use App\Models\PrintOrder;
use App\Models\Shop;
use App\Models\User;
use App\Ordering\PageSelection;
use App\Support\AuditLogger;
use App\Support\OrderData;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\URL;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Orders waiting to be printed, and printing them. */
class OrderController
{
    public function index(Request $request, Shop $shop): Response
    {
        Gate::authorize('viewAny', [PrintOrder::class, $shop]);
        /** @var User $user */
        $user = $request->user();
        $branchId = ShopMembership::active($user, $shop)?->employee?->branch_id;

        $orders = PrintOrder::query()
            ->whereNotNull('submitted_at')
            ->when($branchId !== null, fn ($query) => $query->where('branch_id', $branchId))
            ->where(fn ($query) => $query
                ->whereIn('status', [PrintOrderStatus::Pending, PrintOrderStatus::Accepted, PrintOrderStatus::Printing])
                // A failed order is only worth showing while it can be tried again.
                ->orWhere(fn ($query) => $query->where('status', PrintOrderStatus::Failed)
                    ->whereHas('files', fn ($files) => $files->where('status', PrintFileStatus::Stored)->where('expires_at', '>', now()))))
            ->with(['branch', 'items.file'])
            ->oldest('submitted_at')->limit(200)->get();

        return Inertia::render('Shop/Orders', [
            'currency' => $shop->currency,
            'orders' => $orders->map(fn (PrintOrder $order) => [
                'id' => $order->public_id,
                ...OrderData::present($order),
                'branch' => $order->branch?->name,
                'submittedAt' => $order->submitted_at?->toIso8601String(),
            ]),
        ]);
    }

    public function show(Shop $shop, PrintOrder $order): Response
    {
        Gate::authorize('view', $order);
        $order->load(['branch', 'items' => fn ($query) => $query->orderBy('position'), 'items.file']);
        $job = PrintJob::query()->where('print_order_id', $order->id)->with('operator')->latest('id')->first();

        return Inertia::render('Shop/Order', [
            'currency' => $shop->currency,
            'order' => [
                'id' => $order->public_id,
                ...OrderData::present($order),
                'branch' => $order->branch?->name,
                'sessionReference' => $order->session_reference,
                'submittedAt' => $order->submitted_at?->toIso8601String(),
            ],
            // The exact pages to print for each item, so the browser never has to interpret them.
            'pages' => $order->items->mapWithKeys(fn ($item) => [
                $item->public_id => PageSelection::parse($item->page_selection, $item->page_count)->pages,
            ]),
            'job' => $job === null ? null : [
                'operator' => $job->operator?->name,
                'startedAt' => $job->started_at->toIso8601String(),
                'failure' => PrintFailure::tryFrom((string) $job->failure_reason)?->label(),
            ],
            'failures' => array_map(
                fn (PrintFailure $failure) => ['value' => $failure->value, 'label' => $failure->label()],
                PrintFailure::cases(),
            ),
        ]);
    }

    /** Hands out an address that works for two minutes, and only for staff who may open this order. */
    public function open(Request $request, Shop $shop, PrintOrder $order, PrintFile $file, AuditLogger $audit): JsonResponse
    {
        abort_unless($file->isAccessible(), 410);
        Gate::authorize('preview', $file);
        $audit->record('document.opened', $request->user(), $shop, $file);

        return response()->json(['url' => URL::temporarySignedRoute(
            'shop.orders.files.content',
            now()->addMinutes(2),
            ['shop' => $shop, 'order' => $order, 'file' => $file],
            absolute: false,
        )])->header('Cache-Control', 'no-store, private');
    }

    public function content(Shop $shop, PrintOrder $order, PrintFile $file, DocumentResponse $response): StreamedResponse
    {
        // The signature alone is never enough: the person and the file are checked again.
        abort_unless($file->isAccessible(), 410);
        Gate::authorize('preview', $file);

        return $response->for($file);
    }

    public function startPrinting(Request $request, Shop $shop, PrintOrder $order, StartPrinting $start): RedirectResponse
    {
        Gate::authorize('print', $order);
        /** @var User $user */
        $user = $request->user();
        $start->handle($order, $user);

        return back();
    }

    public function recordResult(Request $request, Shop $shop, PrintOrder $order, RecordPrintResult $record): RedirectResponse
    {
        Gate::authorize('print', $order);
        $data = $request->validate([
            'printed' => ['required', 'boolean'],
            'failure' => ['required_if_declined:printed', 'nullable', Rule::enum(PrintFailure::class)],
        ], ['failure.required_if_declined' => 'Choose what went wrong.']);
        /** @var User $user */
        $user = $request->user();
        $printed = $request->boolean('printed');
        $record->handle($order, $user, $printed ? null : PrintFailure::from($data['failure']));

        return back()->with('notice', $printed
            ? "Order {$order->reference} is marked as printed. Its files will now be deleted."
            : 'Marked as failed. You can try again until the files are deleted.');
    }
}
