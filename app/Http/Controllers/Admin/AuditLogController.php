<?php

namespace App\Http\Controllers\Admin;

use App\Models\AuditLog;
use App\Models\PlatformSetting;
use App\Tenancy\ShopContext;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Date;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** Who did what. The log cannot be changed, here or anywhere else in the application. */
class AuditLogController
{
    /** The first part of an action's name. */
    private const AREAS = ['auth', 'admin', 'platform', 'privacy', 'deletion', 'shop', 'branch', 'subscription', 'plan', 'ad', 'employee', 'order', 'payment', 'document', 'pricing', 'printer', 'qr_code'];

    public function __invoke(Request $request, ShopContext $context): Response
    {
        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'area' => ['nullable', Rule::in(self::AREAS)],
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d'],
        ]);
        $timezone = PlatformSetting::current()->timezone;
        $day = fn (string $date) => Date::createFromFormat('!Y-m-d', $date, $timezone);
        $like = '%'.addcslashes($filters['search'] ?? '', '%_\\').'%';

        $logs = $context->runPlatformWide(fn () => AuditLog::query()
            ->with(['shop' => fn ($query) => $query->withTrashed(), 'actor' => fn ($query) => $query->withTrashed()])
            ->when($filters['area'] ?? null, fn ($query, $area) => $query->where('action', 'like', addcslashes($area, '_').'.%'))
            ->when($filters['from'] ?? null, fn ($query, $from) => $query->where('created_at', '>=', $day($from)->utc()))
            ->when($filters['to'] ?? null, fn ($query, $to) => $query->where('created_at', '<', $day($to)->addDay()->utc()))
            ->when($filters['search'] ?? null, fn ($query) => $query->where(fn ($query) => $query
                ->whereHas('shop', fn ($shop) => $shop->withTrashed()->where('name', 'like', $like))
                ->orWhereHas('actor', fn ($actor) => $actor->withTrashed()->where(fn ($actor) => $actor->where('name', 'like', $like)->orWhere('email', 'like', $like)))))
            ->latest('id')->simplePaginate(50)->withQueryString());

        return Inertia::render('Admin/AuditLog', [
            'filters' => array_map(fn (string $key) => $filters[$key] ?? '', ['search' => 'search', 'area' => 'area', 'from' => 'from', 'to' => 'to']),
            'areas' => self::AREAS,
            'logs' => array_map(fn (AuditLog $log) => [
                'id' => $log->public_id,
                'at' => $log->created_at->toIso8601String(),
                'action' => $log->action,
                'actor' => $log->actor?->name,
                'role' => $log->actor_role,
                'shop' => $log->shop?->name,
                'details' => $log->details,
                'address' => $log->ip_address,
            ], $logs->items()),
            'pages' => ['previous' => $logs->previousPageUrl(), 'next' => $logs->nextPageUrl()],
        ]);
    }
}
