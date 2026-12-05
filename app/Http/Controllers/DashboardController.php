<?php

namespace App\Http\Controllers;

use App\Models\ReferenceItem;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use App\Services\Stock\PublicStockBoard;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class DashboardController extends Controller
{
    public function index(Request $request, PublicStockBoard $board): Response|RedirectResponse
    {
        $user = $request->user();

        // Akun portal rumah sakit diarahkan ke portalnya sendiri.
        if ($user->isHospitalUser()) {
            return to_route('portal.index');
        }

        return Inertia::render('dashboard', [
            'stockRows' => $board->dashboardRows(),
            'manualEnabled' => $board->isManualEnabled(),
            'updatedAt' => $board->updatedAt()?->toIso8601String(),
            'can' => [
                'editPublicStock' => $this->canEditPublicStock($user),
                'manageComponents' => $user->can('master-data.create') || $this->canEditPublicStock($user),
            ],
        ]);
    }

    public function updatePublicStock(Request $request, PublicStockBoard $board): RedirectResponse
    {
        abort_unless($this->canEditPublicStock($request->user()), 403);

        $validated = $request->validate([
            'rows' => ['required', 'array', 'min:1'],
            'rows.*.id' => ['required', 'integer', Rule::exists('reference_items', 'id')->where('type', 'blood-components')],
            'rows.*.show_public' => ['required', 'boolean'],
            'rows.*.A' => ['required', 'integer', 'min:0', 'max:999999'],
            'rows.*.B' => ['required', 'integer', 'min:0', 'max:999999'],
            'rows.*.O' => ['required', 'integer', 'min:0', 'max:999999'],
            'rows.*.AB' => ['required', 'integer', 'min:0', 'max:999999'],
        ], attributes: [
            'rows' => 'daftar komponen',
            'rows.*.A' => 'jumlah Golongan A',
            'rows.*.B' => 'jumlah Golongan B',
            'rows.*.O' => 'jumlah Golongan O',
            'rows.*.AB' => 'jumlah Golongan AB',
        ]);

        $board->saveManual($validated['rows'], $request->user());

        return back()->with('success', 'Stok darah publik berhasil diperbarui di halaman depan.');
    }

    public function resetPublicStock(Request $request, PublicStockBoard $board): RedirectResponse
    {
        abort_unless($this->canEditPublicStock($request->user()), 403);
        $board->resetToAutomatic($request->user());

        return back()->with('success', 'Stok darah publik dikembalikan ke perhitungan otomatis dari kantong rilis.');
    }

    public function storeComponent(Request $request, AuditLogger $auditLogger): RedirectResponse
    {
        abort_unless($request->user()->can('master-data.create') || $this->canEditPublicStock($request->user()), 403);

        $validated = $request->validate([
            'code' => [
                'required',
                'string',
                'max:20',
                'alpha_dash',
                Rule::unique('reference_items', 'code')->where('type', 'blood-components'),
            ],
            'name' => ['required', 'string', 'max:120'],
            'show_public' => ['boolean'],
        ], attributes: [
            'code' => 'kode komponen',
            'name' => 'nama komponen',
        ]);

        $item = ReferenceItem::query()->create([
            'type' => 'blood-components',
            'code' => strtoupper(trim($validated['code'])),
            'name' => trim($validated['name']),
            'is_active' => true,
            'sort_order' => (int) ReferenceItem::query()->ofType('blood-components')->max('sort_order') + 10,
            'attributes' => [
                'show_public' => ($validated['show_public'] ?? true) ? 'yes' : 'no',
            ],
        ]);

        $auditLogger->log('master_data.created', $item);

        return back()->with('success', "Jenis komponen {$item->name} ditambahkan.");
    }

    protected function canEditPublicStock(User $user): bool
    {
        return ! $user->isHospitalUser()
            && ($user->can('stock-settings.update') || $user->can('blood-stock.create') || $user->can('website-content.update'));
    }
}
