<?php

namespace App\Http\Controllers\Admin;

use App\Documents\DeletionMonitor;
use App\Enums\PrintFileStatus;
use App\Jobs\EraseDocument;
use App\Models\DeletionHealth;
use App\Models\DeletionLog;
use App\Models\PrintFile;
use App\Tenancy\ShopContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** Shows whether documents really get deleted. No file names, contents or storage paths. */
class DeletionController
{
    public function __construct(private readonly ShopContext $context, private readonly DeletionMonitor $monitor) {}

    public function index(Request $request): Response
    {
        $data = $request->validate(['search' => ['nullable', 'string', 'max:20']]);
        // References contain no wildcards, so anything else can be dropped.
        $search = (string) preg_replace('/[^A-Z0-9-]/', '', strtoupper($data['search'] ?? ''));
        $health = DeletionHealth::current();

        return Inertia::render('Admin/Deletions', [
            'search' => $search,
            'health' => [
                'isSweeping' => $this->monitor->isSweeping(),
                'queueIsStalled' => $this->monitor->queueIsStalled(),
                'sweptAt' => $health->swept_at?->toIso8601String(),
                'checkedAt' => $health->checked_at?->toIso8601String(),
                'leftoversRemoved' => $health->leftovers_removed,
            ],
            ...$this->context->runPlatformWide(fn (): array => [
                'stored' => PrintFile::query()->where('status', PrintFileStatus::Stored)->where('expires_at', '>', now())->count(),
                'day' => $this->lastDay(),
                'troubled' => $this->troubled(),
                'logs' => $this->logs($search),
            ]),
        ]);
    }

    /** Tries again now. The job refuses any file that is not due, so this cannot delete one early. */
    public function retry(string $file): RedirectResponse
    {
        $id = $this->context->runPlatformWide(fn () => PrintFile::query()->where('public_id', $file)->firstOrFail()->id);
        EraseDocument::dispatchSync($id);

        $isGone = $this->context->runPlatformWide(fn () => PrintFile::query()->whereKey($id)->where('status', '!=', PrintFileStatus::Deleted)->doesntExist());

        return back()->with('notice', $isGone ? 'The document is deleted and checked.' : 'It could not be deleted yet. The server keeps trying.');
    }

    /** @return array{verified: int, slowest: int} */
    private function lastDay(): array
    {
        $row = DeletionLog::query()->where('verified_at', '>=', now()->subDay())->toBase()
            ->selectRaw('count(*) as verified, coalesce(max(timestampdiff(second, due_at, verified_at)), 0) as slowest')->first();

        return ['verified' => (int) $row?->verified, 'slowest' => max(0, (int) $row?->slowest)];
    }

    /** @return list<array<string, mixed>> */
    private function troubled(): array
    {
        $files = $this->monitor->troubled()->with(['shop', 'order'])->oldest('expires_at')->limit(50)->get();
        $logs = DeletionLog::query()->whereIn('file_public_id', $files->pluck('public_id'))->get()->keyBy('file_public_id');

        return array_values($files->map(fn (PrintFile $file) => [
            'id' => $file->public_id,
            'shop' => $file->shop->name,
            'reference' => $file->order?->reference,
            'dueAt' => ($logs->get($file->public_id)->due_at ?? $file->expires_at)->toIso8601String(),
            'attempts' => $logs->get($file->public_id)->attempts ?? 0,
            'error' => $logs->get($file->public_id)?->error_code,
        ])->all());
    }

    /** @return array<string, mixed> */
    private function logs(string $search): array
    {
        $logs = DeletionLog::query()->with('shop')
            ->when($search !== '', fn ($query) => $query->where('order_reference', 'like', "%{$search}%"))
            ->latest('id')->simplePaginate(25)->withQueryString();

        return [
            'data' => array_map(fn (DeletionLog $log) => [
                'id' => $log->public_id,
                'shop' => $log->shop->name,
                'reference' => $log->order_reference,
                'trigger' => $log->trigger->value,
                'status' => $log->status->value,
                'dueAt' => $log->due_at->toIso8601String(),
                'delay' => $log->verified_at === null ? null : max(0, (int) $log->due_at->diffInSeconds($log->verified_at)),
            ], $logs->items()),
            'previous' => $logs->previousPageUrl(),
            'next' => $logs->nextPageUrl(),
        ];
    }
}
