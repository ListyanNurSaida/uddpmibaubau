<?php

namespace App\Http\Controllers\Stock;

use App\Actions\Stock\RecordStockMovement;
use App\Http\Controllers\Controller;
use App\Models\BloodComponent;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Exists;

/**
 * Transaksi per kantong. Otorisasi per jenis transaksi; aturan status dan
 * persyaratan dijaga di RecordStockMovement/StockLedger.
 */
class StockMovementController extends Controller
{
    public function __construct(protected RecordStockMovement $movements) {}

    public function release(Request $request, BloodComponent $component): RedirectResponse
    {
        Gate::authorize('blood-release.approve');
        $this->movements->release($component, $request->user());

        return back()->with('success', "{$component->component_number} dirilis dan tersedia.");
    }

    public function hold(Request $request, BloodComponent $component): RedirectResponse
    {
        Gate::authorize('blood-stock.create');
        $this->movements->hold($component, $this->reason($request), $request->user());

        return back()->with('success', "{$component->component_number} dikembalikan ke karantina.");
    }

    public function transfer(Request $request, BloodComponent $component): RedirectResponse
    {
        Gate::authorize('blood-stock.create');
        $validated = $request->validate([
            'storage_location_id' => ['required', $this->locationRule()],
            'reason' => ['nullable', 'string', 'max:500'],
        ], attributes: ['storage_location_id' => 'lokasi tujuan']);

        $this->movements->transfer($component, (int) $validated['storage_location_id'], $validated['reason'] ?? null, $request->user());

        return back()->with('success', 'Lokasi penyimpanan dipindahkan.');
    }

    public function return(Request $request, BloodComponent $component): RedirectResponse
    {
        Gate::authorize('blood-stock.create');
        $validated = $request->validate([
            'reason' => ['required', 'string', 'min:5', 'max:500'],
            'storage_location_id' => ['required', $this->locationRule()],
        ], attributes: ['reason' => 'alasan retur', 'storage_location_id' => 'lokasi penyimpanan']);

        $this->movements->return($component, $validated['reason'], (int) $validated['storage_location_id'], $request->user());

        return back()->with('success', 'Retur dicatat. Kantong masuk karantina untuk dinilai ulang.');
    }

    public function discard(Request $request, BloodComponent $component): RedirectResponse
    {
        Gate::authorize('blood-disposal.create');
        $validated = $request->validate([
            'reason' => ['required', 'string', 'min:5', 'max:500'],
            'evidence' => ['nullable', 'file', 'mimes:pdf,jpg,jpeg,png', 'max:4096'],
        ], attributes: ['reason' => 'alasan pemusnahan', 'evidence' => 'berita acara/bukti']);

        $path = $request->file('evidence')?->store('stock-evidence', 'local');
        $this->movements->discard($component, $validated['reason'], $path, $request->user());

        return back()->with('success', 'Pemusnahan dicatat.');
    }

    protected function reason(Request $request): string
    {
        return $request->validate(['reason' => ['required', 'string', 'min:5', 'max:500']], attributes: ['reason' => 'alasan'])['reason'];
    }

    protected function locationRule(): Exists
    {
        return Rule::exists('reference_items', 'id')->where('type', 'storage-locations')->where('is_active', true)->whereNull('deleted_at');
    }
}
