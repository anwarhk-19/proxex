<?php

namespace App\Http\Controllers\Shop;

use App\Enums\EmployeePermission;
use App\Enums\PaperSize;
use App\Models\Printer;
use App\Models\Shop;
use App\Models\ShopBranch;
use App\Support\AuditLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The shop's list of printers. A browser cannot see or choose real printers, so
 * this only helps staff pick the right one and records which was used.
 */
class PrinterController
{
    public function index(Shop $shop): Response
    {
        Gate::authorize(EmployeePermission::ManagePrinters->value, $shop);

        return Inertia::render('Shop/Printers', [
            'printers' => Printer::query()->with('branch')->orderBy('name')->get()->map(fn (Printer $printer) => [
                'id' => $printer->public_id,
                'name' => $printer->name,
                'model' => $printer->model,
                'location' => $printer->location,
                'branch' => $printer->branch?->public_id,
                'branchName' => $printer->branch?->name,
                'supports_color' => $printer->supports_color,
                'supports_duplex' => $printer->supports_duplex,
                'paper_sizes' => $printer->paper_sizes->map->value->values(),
                'is_default' => $printer->is_default,
                'is_active' => $printer->is_active,
            ]),
            'branches' => ShopBranch::query()->where('is_active', true)->orderBy('name')->get()
                ->map(fn (ShopBranch $branch) => ['id' => $branch->public_id, 'name' => $branch->name]),
        ]);
    }

    public function store(Request $request, Shop $shop, AuditLogger $audit): RedirectResponse
    {
        return $this->save($request, $shop, new Printer, $audit, 'printer.added', 'Printer added.');
    }

    public function update(Request $request, Shop $shop, Printer $printer, AuditLogger $audit): RedirectResponse
    {
        return $this->save($request, $shop, $printer, $audit, 'printer.updated', 'Printer saved.');
    }

    public function destroy(Request $request, Shop $shop, Printer $printer, AuditLogger $audit): RedirectResponse
    {
        Gate::authorize(EmployeePermission::ManagePrinters->value, $shop);
        // Kept as a hidden row, because past print jobs refer to it.
        $printer->delete();
        $audit->record('printer.removed', $request->user(), $shop, $printer);

        return back()->with('notice', 'Printer removed.');
    }

    private function save(Request $request, Shop $shop, Printer $printer, AuditLogger $audit, string $action, string $notice): RedirectResponse
    {
        Gate::authorize(EmployeePermission::ManagePrinters->value, $shop);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'model' => ['nullable', 'string', 'max:100'],
            'location' => ['nullable', 'string', 'max:100'],
            'branch' => ['nullable', 'string'],
            'supports_color' => ['required', 'boolean'],
            'supports_duplex' => ['required', 'boolean'],
            'paper_sizes' => ['required', 'array', 'min:1'],
            'paper_sizes.*' => ['distinct', Rule::enum(PaperSize::class)],
            'is_default' => ['required', 'boolean'],
            'is_active' => ['required', 'boolean'],
        ], ['paper_sizes.required' => 'Choose at least one paper size.']);

        $branch = filled($data['branch'] ?? null) ? ShopBranch::query()->where('public_id', $data['branch'])->first() : null;

        if (filled($data['branch'] ?? null) && $branch === null) {
            throw ValidationException::withMessages(['branch' => 'Choose a branch from the list.']);
        }

        DB::transaction(function () use ($request, $shop, $printer, $data, $branch, $audit, $action): void {
            // Locking the shop keeps two people from making two printers the default.
            Shop::query()->lockForUpdate()->findOrFail($shop->id);
            $printer->fill(Arr::except($data, 'branch'));
            $printer->branch_id = $branch?->id;
            $printer->is_default = $data['is_default'] && $data['is_active'];
            $printer->save();

            if ($printer->is_default) {
                Printer::query()->whereKeyNot($printer->id)->where('branch_id', $printer->branch_id)->update(['is_default' => false]);
            }

            $audit->record($action, $request->user(), $shop, $printer);
        });

        return back()->with('notice', $notice);
    }
}
