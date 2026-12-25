<?php

namespace App\Http\Controllers\Shop;

use App\Actions\IssueQrCode;
use App\Http\Controllers\Controller;
use App\Models\QrCode;
use App\Support\QrImage;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Inertia\Inertia;
use Inertia\Response;

class QrCodeController extends Controller
{
    public function __construct(private readonly QrImage $image) {}

    public function show(Request $request): Response
    {
        $code = $this->code($request);

        return Inertia::render('Shop/QrCode', ['url' => $this->image->url($code), 'image' => $this->dataUri($code)]);
    }

    public function replace(Request $request, IssueQrCode $issue): RedirectResponse
    {
        $issue->handle($this->user($request), $this->shop($request));

        return back()->with('notice', 'New QR code created. Print a new poster.');
    }

    public function download(Request $request): HttpResponse
    {
        return response($this->image->png($this->code($request)), 200, [
            'Content-Type' => 'image/png',
            'Content-Disposition' => 'attachment; filename="qr-code.png"',
        ]);
    }

    public function poster(Request $request): Response
    {
        return Inertia::render('Shop/QrPoster', [
            'card' => $this->shop($request)->only(['name', 'phone', 'address']),
            'image' => $this->dataUri($this->code($request)),
        ]);
    }

    private function code(Request $request): QrCode
    {
        return $this->shop($request)->qrCode()->firstOrFail();
    }

    private function dataUri(QrCode $code): string
    {
        return 'data:image/svg+xml;base64,'.base64_encode($this->image->svg($code));
    }
}
