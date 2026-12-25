<?php

namespace App\Http\Controllers\Shop;

use App\Access\ShopMembership;
use App\Actions\DecideOrder;
use App\Actions\RecordPrintResult;
use App\Actions\StartPrinting;
use App\Documents\DocumentResponse;
use App\Enums\PrintFailure;
use App\Enums\RefundReason;
use App\Models\Payment;
use App\Models\PaymentRefund;
use App\Models\Printer;
use App\Models\PrintFile;
use App\Models\PrintJob;
use App\Models\PrintOrder;
use App\Models\Shop;
use App\Models\User;
use App\Ordering\OrderList;
use App\Ordering\PageSelection;
use App\Ordering\ShopOrders;
use App\Support\AuditLogger;
use App\Support\OrderData;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\URL;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Orders waiting to be printed, and printing them. */
class OrderController
{
    public function index(Request $request, Shop $shop): Response
    {
        Gate::authorize('viewAny', [PrintOrder::class, $shop]);
        $data = $request->validate(['list' => ['nullable', Rule::enum(OrderList::class)], 'search' => ['nullable', 'string', 'max:20']]);
        $list = OrderList::tryFrom($data['list'] ?? '') ?? OrderList::Open;
        // References contain no wildcards, so anything else can be dropped.
        $search = (string) preg_replace('/[^A-Z0-9-]/', '', strtoupper($data['search'] ?? ''));

        /** @var User $user */
        $user = $request->user();
        $all = new ShopOrders(ShopMembership::active($user, $shop) ?? abort(403));
        // A search looks through every list, because staff may not know how an order ended.
        $orders = ($search === '' ? $all->in($list) : $all->query()->where('reference', 'like', "%{$search}%"))
            ->with(['branch', 'items.file', 'payments'])
            ->orderBy('submitted_at', $search !== '' || $list->isHistory() ? 'desc' : 'asc')
            ->paginate(25)->withQueryString();

        return Inertia::render('Shop/Orders', [
            'currency' => $shop->currency,
            'lists' => array_map(fn (OrderList $list) => ['value' => $list->value, 'label' => $list->label()], OrderList::cases()),
            'list' => $list->value,
            'search' => $search,
            'counts' => $all->openCounts(),
            'orders' => array_map(OrderData::forShop(...), $orders->items()),
            'pages' => ['total' => $orders->total(), 'previous' => $orders->previousPageUrl(), 'next' => $orders->nextPageUrl()],
        ]);
    }

    public function show(Request $request, Shop $shop, PrintOrder $order): Response
    {
        Gate::authorize('view', $order);
        $withPerson = ['recordedBy' => fn ($query) => $query->withTrashed()];
        $order->load(['payments' => fn ($query) => $query->whereNotNull('paid_at')->orderBy('id')->with([...$withPerson, 'refunds' => fn ($query) => $query->orderBy('id')->with($withPerson)]), 'branch', 'items' => fn ($query) => $query->orderBy('position'), 'items.file']);
        $job = PrintJob::query()->where('print_order_id', $order->id)->with(['operator', 'printer' => fn ($query) => $query->withTrashed()])->latest('id')->first();

        return Inertia::render('Shop/Order', [
            'currency' => $shop->currency,
            'order' => OrderData::forShop($order),
            'canDecide' => $request->user()?->can('updateStatus', $order) ?? false,
            'canRecordPayments' => $request->user()?->can('recordPayments', $order) ?? false,
            'payments' => $order->payments->map(fn (Payment $payment) => [
                'id' => $payment->public_id,
                'method' => $payment->method->value,
                'amount' => $payment->amount_minor,
                'refunded' => $payment->refunded_minor,
                'paidAt' => $payment->paid_at?->toIso8601String(),
                'by' => $payment->recordedBy?->name,
                'refunds' => $payment->refunds->map(fn (PaymentRefund $refund) => [
                    'id' => $refund->public_id,
                    'amount' => $refund->amount_minor,
                    'reason' => RefundReason::tryFrom((string) $refund->reason)?->label(),
                    'at' => $refund->completed_at?->toIso8601String(),
                    'by' => $refund->recordedBy?->name,
                ]),
            ]),
            'refundReasons' => array_map(fn (RefundReason $reason) => ['value' => $reason->value, 'label' => $reason->label()], RefundReason::cases()),
            // The exact pages to print for each item, so the browser never has to interpret them.
            'pages' => $order->items->mapWithKeys(fn ($item) => [
                $item->public_id => PageSelection::parse($item->page_selection, $item->page_count)->pages,
            ]),
            'job' => $job === null ? null : [
                'operator' => $job->operator?->name,
                'printer' => $job->printer?->name,
                'startedAt' => $job->started_at->toIso8601String(),
                'failure' => PrintFailure::tryFrom((string) $job->failure_reason)?->label(),
            ],
            'printers' => $this->printersFor($order)->orderByDesc('is_default')->orderBy('name')->get()->map(fn (Printer $printer) => [
                'id' => $printer->public_id,
                'name' => $printer->name,
                'location' => $printer->location,
                'color' => $printer->supports_color,
                'duplex' => $printer->supports_duplex,
                'papers' => $printer->paper_sizes->map->value->values(),
            ]),
            'failures' => array_map(
                fn (PrintFailure $failure) => ['value' => $failure->value, 'label' => $failure->label()],
                PrintFailure::cases(),
            ),
        ]);
    }

    public function accept(Request $request, Shop $shop, PrintOrder $order, DecideOrder $decide): RedirectResponse
    {
        Gate::authorize('updateStatus', $order);
        /** @var User $user */
        $user = $request->user();
        $decide->accept($order, $user);

        return back()->with('notice', "Order {$order->reference} accepted.");
    }

    public function cancel(Request $request, Shop $shop, PrintOrder $order, DecideOrder $decide): RedirectResponse
    {
        Gate::authorize('updateStatus', $order);
        /** @var User $user */
        $user = $request->user();
        $decide->cancel($order, $user);

        return back()->with('notice', "Order {$order->reference} cancelled.");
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
        $id = $request->validate(['printer' => ['nullable', 'string', 'max:26']])['printer'] ?? null;
        $printer = $id === null ? null : $this->printersFor($order)->where('public_id', $id)->first();

        if ($id !== null && $printer === null) {
            throw ValidationException::withMessages(['order' => 'That printer is no longer available. Choose another.']);
        }

        $start->handle($order, $user, $printer);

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

    /** @return Builder<Printer> the active printers of the order's branch, and those of the whole shop */
    private function printersFor(PrintOrder $order): Builder
    {
        return Printer::query()->where('is_active', true)->when($order->branch_id !== null, fn (Builder $query) => $query
            ->where(fn (Builder $query) => $query->whereNull('branch_id')->orWhere('branch_id', $order->branch_id)));
    }
}
