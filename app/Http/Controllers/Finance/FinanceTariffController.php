<?php

namespace App\Http\Controllers\Finance;

use App\Http\Controllers\Controller;
use App\Models\FinanceTariff;
use App\Models\ReferenceItem;
use App\Services\Audit\AuditLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Tarif penggantian BPPD per jenis komponen darah sesuai penetapan resmi UDD.
 */
class FinanceTariffController extends Controller
{
    public function __construct(protected AuditLogger $auditLogger) {}

    public function index(Request $request): Response
    {
        Gate::authorize('finance-tariffs.view');

        $tariffs = FinanceTariff::query()
            ->with(['componentType:id,code,name', 'updater:id,name'])
            ->orderByDesc('is_active')
            ->orderByDesc('effective_from')
            ->get()
            ->map(fn (FinanceTariff $t) => [
                'id' => $t->id,
                'component_type_id' => $t->component_type_id,
                'component' => $t->componentType->code.' — '.$t->componentType->name,
                'amount' => $t->amount,
                'effective_from' => $t->effective_from->toDateString(),
                'legal_basis' => $t->legal_basis,
                'is_active' => $t->is_active,
                'updater' => $t->updater?->name,
            ]);

        return Inertia::render('finance/tariffs', [
            'tariffs' => $tariffs,
            'components' => ReferenceItem::query()->where('type', 'blood-components')->orderBy('code')->get(['id', 'code', 'name']),
            'can' => [
                'create' => $request->user()->can('finance-tariffs.create'),
                'update' => $request->user()->can('finance-tariffs.update'),
            ],
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        Gate::authorize('finance-tariffs.create');
        $validated = $request->validate([
            'component_type_id' => ['required', Rule::exists('reference_items', 'id')->where('type', 'blood-components')],
            'amount' => ['required', 'integer', 'min:0'],
            'effective_from' => ['required', 'date'],
            'legal_basis' => ['nullable', 'string', 'max:150'],
        ]);

        // Nonaktifkan tarif aktif sebelumnya untuk komponen yang sama agar selalu satu tarif berlaku.
        FinanceTariff::query()
            ->where('component_type_id', $validated['component_type_id'])
            ->where('is_active', true)
            ->update(['is_active' => false]);

        $tariff = FinanceTariff::query()->create([
            ...$validated,
            'is_active' => true,
            'updated_by' => $request->user()->id,
        ]);

        $this->auditLogger->log('finance.tariff_created', $tariff, newValues: [
            'component_type_id' => $tariff->component_type_id,
            'amount' => $tariff->amount,
            'effective_from' => $tariff->effective_from->toDateString(),
        ]);

        return back()->with('success', 'Tarif BPPD komponen darah disimpan.');
    }

    public function update(Request $request, FinanceTariff $tariff): RedirectResponse
    {
        Gate::authorize('finance-tariffs.update');
        $validated = $request->validate([
            'amount' => ['required', 'integer', 'min:0'],
            'effective_from' => ['required', 'date'],
            'legal_basis' => ['nullable', 'string', 'max:150'],
            'is_active' => ['boolean'],
        ]);

        $old = $tariff->only(['amount', 'is_active']);
        $tariff->update([...$validated, 'updated_by' => $request->user()->id]);

        $this->auditLogger->log('finance.tariff_updated', $tariff, oldValues: $old, newValues: $tariff->only(['amount', 'is_active']));

        return back()->with('success', 'Tarif BPPD diperbarui.');
    }
}
