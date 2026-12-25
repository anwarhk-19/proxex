<?php

namespace App\Http\Controllers\Shop;

use App\Actions\IssueQrCode;
use App\Enums\EmployeePermission;
use App\Enums\QrCodeStatus;
use App\Models\QrCode;
use App\Models\Shop;
use App\Models\ShopBranch;
use App\Models\User;
use App\Support\QrImage;
use App\Support\ShopData;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class QrCodeController
{
    public function __construct(private readonly QrImage $image, private readonly IssueQrCode $issue) {}

    public function index(Shop $shop): Response
    {
        $this->authorize($shop);
        $codes = QrCode::query()->where('status', QrCodeStatus::Active)->get()->keyBy(fn (QrCode $code) => $code->branch_id ?? 0);
        $branches = ShopBranch::query()->where('is_active', true)->orderByDesc('is_primary')->orderBy('name')->get();

        return Inertia::render('Shop/QrCodes', [
            'isActive' => $shop->status->value === 'active',
            'places' => [
                ['branch' => null, 'name' => 'Whole shop', 'code' => $this->present($codes->get(0))],
                ...$branches->map(fn (ShopBranch $branch) => [
                    'branch' => $branch->public_id,
                    'name' => $branch->name,
                    'code' => $this->present($codes->get($branch->id)),
                ]),
            ],
        ]);
    }

    /** Creates the first code for the shop or a branch, or replaces the current one. */
    public function store(Request $request, Shop $shop): RedirectResponse
    {
        $this->authorize($shop);
        $data = $request->validate([
            'branch' => ['nullable', 'string', Rule::exists('shop_branches', 'public_id')
                ->where('shop_id', $shop->id)->where('is_active', true)->whereNull('deleted_at')],
        ]);
        $branch = isset($data['branch']) ? ShopBranch::query()->where('public_id', $data['branch'])->firstOrFail() : null;

        $this->issue->handle($this->user($request), $shop, $branch);

        return back()->with('notice', 'New QR code created.');
    }

    public function destroy(Request $request, Shop $shop, QrCode $code): RedirectResponse
    {
        $this->authorize($shop);
        $this->ensureActive($code);
        $this->issue->revoke($this->user($request), $shop, $code);

        return back()->with('notice', 'QR code turned off.');
    }

    public function download(Shop $shop, QrCode $code, string $format): HttpResponse
    {
        $this->authorize($shop);
        $this->ensureActive($code);

        [$contents, $type] = $format === 'png'
            ? [$this->image->png($code), 'image/png']
            : [$this->image->svg($code), 'image/svg+xml'];

        return response($contents, 200, [
            'Content-Type' => $type,
            'Content-Disposition' => "attachment; filename=\"{$shop->slug}-qr-code.{$format}\"",
        ]);
    }

    public function poster(Shop $shop, QrCode $code): Response
    {
        $this->authorize($shop);
        $this->ensureActive($code);

        return Inertia::render('Shop/QrPoster', [
            'card' => ShopData::publicCard($shop),
            'branch' => $code->branch?->name,
            'image' => $this->dataUri($code),
        ]);
    }

    /** @return array{id: string, url: string, image: string, scans: int, lastScannedAt: ?string}|null */
    private function present(?QrCode $code): ?array
    {
        return $code === null ? null : [
            'id' => $code->public_id,
            'url' => $this->image->url($code),
            'image' => $this->dataUri($code),
            'scans' => $code->scan_count,
            'lastScannedAt' => $code->last_scanned_at?->toIso8601String(),
        ];
    }

    private function dataUri(QrCode $code): string
    {
        return 'data:image/svg+xml;base64,'.base64_encode($this->image->svg($code));
    }

    private function ensureActive(QrCode $code): void
    {
        abort_if($code->status !== QrCodeStatus::Active, 404);
    }

    private function authorize(Shop $shop): void
    {
        Gate::authorize(EmployeePermission::ManageQrCodes->value, $shop);
    }

    private function user(Request $request): User
    {
        /** @var User */
        return $request->user();
    }
}
