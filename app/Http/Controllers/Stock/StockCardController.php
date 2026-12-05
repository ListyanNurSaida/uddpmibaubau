<?php

namespace App\Http\Controllers\Stock;

use App\Http\Controllers\Controller;
use App\Models\BloodMovement;
use App\Models\ReferenceItem;
use App\Services\Audit\AuditLogger;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Kartu stok: ledger per jenis komponen dan golongan darah dengan saldo
 * berjalan (saldo = stok fisik di UDD, termasuk karantina).
 */
class StockCardController extends Controller
{
    public function index(Request $request): Response
    {
        Gate::authorize('blood-stock.view');
        $types = ReferenceItem::query()->ofType('blood-components')->orderBy('sort_order')->orderBy('name')->get(['id', 'code', 'name']);
        $filters = $this->filters($request, $types->first()?->id);
        [$opening, $rows] = $filters['component_type_id'] ? $this->ledger($filters, limit: 500) : [0, collect()];

        return Inertia::render('stock/card', [
            'filters' => $filters,
            'types' => $types,
            'abo' => config('stock.abo'),
            'rh' => collect(config('stock.rh'))->map(fn ($label, $value) => ['value' => $value, 'label' => $label])->values(),
            'opening' => $opening,
            'rows' => $rows->values(),
            'closing' => $rows->isEmpty() ? $opening : $rows->last()['balance'],
            'truncated' => $rows->count() >= 500,
            'can' => ['export' => $request->user()->can('blood-stock.export'), 'print' => $request->user()->can('blood-stock.print')],
        ]);
    }

    public function export(Request $request, AuditLogger $auditLogger): StreamedResponse
    {
        Gate::authorize('blood-stock.export');
        $filters = $this->filters($request, null);
        abort_unless($filters['component_type_id'], 422);
        [$opening, $rows] = $this->ledger($filters, limit: null);
        $auditLogger->log('blood_stock.card_exported', metadata: $filters);

        return response()->streamDownload(function () use ($opening, $rows): void {
            $handle = fopen('php://output', 'w');
            fwrite($handle, "\xEF\xBB\xBF");
            fputcsv($handle, ['Waktu', 'Transaksi', 'No. Produk', 'Masuk', 'Keluar', 'Saldo', 'Keterangan', 'Petugas'], ';');
            fputcsv($handle, ['', 'Saldo awal', '', '', '', $opening, '', ''], ';');

            foreach ($rows as $row) {
                fputcsv($handle, [$row['occurred_at'], $row['type_label'], $row['component_number'], $row['in'] ?: '', $row['out'] ?: '', $row['balance'], $row['note'], $row['performer']], ';');
            }

            fclose($handle);
        }, 'kartu-stok-'.now()->format('Ymd-His').'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /**
     * @return array{component_type_id: int|null, abo: string|null, rh: string|null, from: string, to: string, include_status: bool}
     */
    protected function filters(Request $request, ?int $defaultType): array
    {
        return [
            'component_type_id' => $request->integer('component_type_id') ?: $defaultType,
            'abo' => in_array($request->input('abo'), config('stock.abo'), true) ? $request->input('abo') : null,
            'rh' => array_key_exists((string) $request->input('rh'), config('stock.rh')) ? $request->input('rh') : null,
            'from' => ($request->date('from') ?? today()->startOfMonth())->toDateString(),
            'to' => ($request->date('to') ?? today())->toDateString(),
            'include_status' => $request->boolean('include_status'),
        ];
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return array{0: int, 1: Collection<int, array<string, mixed>>}
     */
    protected function ledger(array $filters, ?int $limit): array
    {
        $base = fn () => BloodMovement::query()
            ->where('component_type_id', $filters['component_type_id'])
            ->when($filters['abo'], fn (Builder $q, $abo) => $q->where('abo', $abo))
            ->when($filters['rh'], fn (Builder $q, $rh) => $q->where('rh', $rh));

        $from = Carbon::parse($filters['from'])->startOfDay();
        $to = Carbon::parse($filters['to'])->endOfDay();
        $opening = (int) $base()->where('occurred_at', '<', $from)->sum('quantity');
        $balance = $opening;

        $rows = $base()->whereBetween('occurred_at', [$from, $to])
            ->when(! $filters['include_status'], fn (Builder $q) => $q->where('quantity', '!=', 0))
            ->with(['component:id,component_number', 'performer:id,name', 'hospital:id,name'])
            ->orderBy('occurred_at')->orderBy('id')
            ->when($limit, fn (Builder $q, $limit) => $q->limit($limit))
            ->get()
            ->map(function (BloodMovement $movement) use (&$balance): array {
                $balance += $movement->quantity;

                return [
                    'id' => $movement->id,
                    'occurred_at' => $movement->occurred_at->toIso8601String(),
                    'type' => $movement->type,
                    'type_label' => config("stock.movement_types.{$movement->type}"),
                    'component_id' => $movement->blood_component_id,
                    'component_number' => $movement->component->component_number,
                    'blood_group' => $movement->abo ? $movement->abo.(config("stock.rh.{$movement->rh}") ?? '') : null,
                    'in' => max(0, $movement->quantity),
                    'out' => max(0, -$movement->quantity),
                    'balance' => $balance,
                    'note' => collect([$movement->hospital?->name, $movement->reference, $movement->reason])->filter()->implode(' · '),
                    'performer' => $movement->performer?->name,
                ];
            });

        return [$opening, $rows];
    }
}
