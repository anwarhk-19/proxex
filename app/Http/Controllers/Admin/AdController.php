<?php

namespace App\Http\Controllers\Admin;

use App\Enums\AdKind;
use App\Models\Ad;
use App\Models\PlatformSetting;
use App\Models\Shop;
use App\Support\AuditLogger;
use App\Support\CleanImage;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class AdController
{
    /** Small formats only, so ads never take over a page. */
    private const SIZES = ['320x50', '320x100', '300x250'];

    public function __construct(private readonly AuditLogger $audit) {}

    public function index(): Response
    {
        $settings = PlatformSetting::current();
        $since = now($settings->timezone)->subDays(29)->toDateString();
        $stats = DB::table('ad_daily_stats')->where('date', '>=', $since)->groupBy('ad_id')
            ->selectRaw('ad_id, sum(views) as views, sum(clicks) as clicks')->get()->keyBy('ad_id');
        $running = Ad::query()->running()->pluck('id')->flip();

        return Inertia::render('Admin/Ads', [
            'ads' => Ad::query()->with('shops')->latest('id')->get()->map(fn (Ad $ad) => [
                'id' => $ad->public_id,
                'kind' => $ad->kind->value,
                'name' => $ad->name,
                'image' => $ad->imageUrl(),
                'alt' => $ad->alt_text,
                'link' => $ad->link_url,
                'code' => $ad->code,
                'size' => "{$ad->width}x{$ad->height}",
                'startsOn' => $ad->starts_on->toDateString(),
                'endsOn' => $ad->ends_on?->toDateString(),
                'isActive' => $ad->is_active,
                'isRunning' => $running->has($ad->id),
                'shops' => $ad->shops->pluck('public_id'),
                'views' => (int) ($stats[$ad->id]->views ?? 0),
                'clicks' => (int) ($stats[$ad->id]->clicks ?? 0),
            ]),
            'shops' => Shop::query()->orderBy('name')->get()->map(fn (Shop $shop) => ['id' => $shop->public_id, 'name' => $shop->name]),
            'today' => now($settings->timezone)->toDateString(),
            'networks' => $settings->only(['google_publisher', 'google_slot', 'ads_txt']),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $this->save($request, new Ad);

        return back()->with('notice', 'Ad added.');
    }

    public function update(Request $request, Ad $ad): RedirectResponse
    {
        $this->save($request, $ad);

        return back()->with('notice', 'Ad saved.');
    }

    public function updateNetworks(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'google_publisher' => ['nullable', 'required_with:google_slot', 'string', 'regex:/^ca-pub-\d{10,17}$/'],
            'google_slot' => ['nullable', 'required_with:google_publisher', 'string', 'regex:/^\d{6,20}$/'],
            'ads_txt' => ['nullable', 'string', 'max:10000'],
        ], [
            'google_publisher.regex' => 'It looks like ca-pub-1234567890123456.',
            'google_slot.regex' => 'Use the number from the ad unit, without anything else.',
            'required_with' => 'Google ads need both numbers.',
        ]);

        DB::transaction(function () use ($request, $data): void {
            $settings = PlatformSetting::query()->lockForUpdate()->findOrFail(1);
            $settings->forceFill($data);
            $changed = array_keys($settings->getDirty());

            if ($changed !== []) {
                $settings->save();
                $this->audit->record('ad.networks_changed', $request->user(), details: ['fields' => $changed]);
            }
        });

        return back()->with('notice', 'Ad networks saved.');
    }

    private function save(Request $request, Ad $ad): void
    {
        $isNew = ! $ad->exists;
        $kind = $isNew ? AdKind::tryFrom((string) $request->input('kind')) : $ad->kind;
        $isBanner = $kind === AdKind::Banner;

        $data = $request->validate([
            ...($isNew ? ['kind' => ['required', Rule::enum(AdKind::class)]] : []),
            'name' => ['required', 'string', 'max:100'],
            'starts_on' => ['required', 'date_format:Y-m-d'],
            'ends_on' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:starts_on'],
            'is_active' => ['required', 'boolean'],
            'shops' => ['array'],
            'shops.*' => ['string', Rule::exists('shops', 'public_id')],
            ...($isBanner ? [
                'image' => [$isNew ? 'required' : 'nullable', 'file', 'max:2048'],
                'alt_text' => ['required', 'string', 'max:150'],
                'link_url' => ['required', 'string', 'max:500', 'url:https'],
            ] : [
                'code' => ['required', 'string', 'max:10000'],
                'size' => ['required', Rule::in(self::SIZES)],
            ]),
        ], ['image.max' => 'Use an image smaller than 2 MB.', 'link_url.url' => 'Use a full address that starts with https://.']);

        $values = Arr::except($data, ['shops', 'image', 'size']);
        $old = null;

        if ($isBanner && $request->hasFile('image')) {
            $image = CleanImage::redraw((string) $request->file('image')->get(), 1200, 'image', 'webp');

            if ($image->width < $image->height * 2) {
                throw ValidationException::withMessages(['image' => 'Use a wide image, at least twice as wide as it is high.']);
            }

            $old = $ad->image_path;
            $path = 'ads/'.Str::random(40).'.webp';
            Storage::disk('public')->put($path, $image->contents);
            $values = [...$values, 'image_path' => $path, 'width' => $image->width, 'height' => $image->height];
        } elseif (! $isBanner) {
            [$width, $height] = explode('x', $data['size']);
            $values = [...$values, 'width' => (int) $width, 'height' => (int) $height];
        }

        DB::transaction(function () use ($request, $ad, $values, $data, $isNew): void {
            $ad->forceFill($values)->save();
            $ad->shops()->sync(Shop::query()->whereIn('public_id', $data['shops'] ?? [])->pluck('id'));
            $this->audit->record($isNew ? 'ad.created' : 'ad.updated', $request->user(), subject: $ad, details: ['ad' => $ad->name]);
        });

        if ($old !== null) {
            Storage::disk('public')->delete($old);
        }
    }
}
