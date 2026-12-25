<?php

namespace App\Http\Controllers\Shop;

use App\Actions\PrintOrders;
use App\Documents\DocumentResponse;
use App\Http\Controllers\Controller;
use App\Models\PrintFile;
use App\Models\PrintOrder;
use App\Models\PrivacySetting;
use App\Ordering\OrderList;
use App\Ordering\PageSelection;
use App\Support\AuditLogger;
use App\Support\OrderData;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\URL;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** What customers sent, and printing it. */
class OrderController extends Controller
{
    public function index(Request $request): Response
    {
        $list = OrderList::tryFrom($request->string('list')->toString()) ?? OrderList::Waiting;
        $sent = PrintOrder::query()->whereNotNull('submitted_at')->with('items.file');

        // Work is done oldest first. History is read newest first.
        $orders = ($list === OrderList::Waiting
            ? $sent->waiting()->oldest('submitted_at')
            : $sent->whereNotIn('id', PrintOrder::query()->waiting()->select('id'))->latest('submitted_at')
        )->paginate(25)->withQueryString();

        return Inertia::render('Shop/Orders', [
            'list' => $list->value,
            'orders' => array_map(OrderData::forShop(...), $orders->items()),
            'pages' => ['previous' => $orders->previousPageUrl(), 'next' => $orders->nextPageUrl()],
        ]);
    }

    public function show(PrintOrder $order): Response
    {
        Gate::authorize('view', $order);
        $order->load(['items' => fn ($query) => $query->orderBy('position'), 'items.file']);

        return Inertia::render('Shop/Order', [
            'order' => OrderData::forShop($order),
            // The exact pages to print for each item, so the browser never has to interpret them.
            'pages' => $order->items->mapWithKeys(fn ($item) => [
                $item->public_id => PageSelection::parse($item->page_selection, $item->page_count)->pages,
            ]),
        ]);
    }

    /** Hands out an address that works for two minutes, and only for the shop. */
    public function open(Request $request, PrintOrder $order, PrintFile $file, AuditLogger $audit): JsonResponse
    {
        abort_unless($file->isAccessible(), 410);
        Gate::authorize('preview', $file);
        $audit->record('document.opened', $this->user($request), $this->shop($request), $file);

        return response()->json(['url' => URL::temporarySignedRoute(
            'shop.orders.files.content',
            now()->addMinutes(2),
            ['order' => $order, 'file' => $file],
            absolute: false,
        )]);
    }

    public function content(PrintOrder $order, PrintFile $file, DocumentResponse $response): StreamedResponse
    {
        // The signature alone is never enough: the person and the file are checked again.
        abort_unless($file->isAccessible(), 410);
        Gate::authorize('preview', $file);

        return $response->for($file);
    }

    public function startPrinting(Request $request, PrintOrder $order, PrintOrders $orders): HttpResponse
    {
        Gate::authorize('print', $order);
        $orders->start($order, $this->user($request));

        return response()->noContent();
    }

    public function finish(Request $request, PrintOrder $order, PrintOrders $orders): RedirectResponse
    {
        Gate::authorize('print', $order);
        $orders->finish($order, $this->user($request));
        $minutes = PrivacySetting::current()->after_print_minutes->value === 1 ? '1 minute' : '2 minutes';

        return redirect()->route('shop.orders.index')->with('notice', "{$order->reference} is printed. Its files destroy themselves in {$minutes}.");
    }

    public function cancel(Request $request, PrintOrder $order, PrintOrders $orders): RedirectResponse
    {
        Gate::authorize('print', $order);
        $orders->cancel($order, $this->user($request));

        return redirect()->route('shop.orders.index')->with('notice', "{$order->reference} is cancelled.");
    }
}
