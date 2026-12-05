<?php

namespace App\Actions\Stock;

use App\Models\BloodComponent;
use App\Models\StockAdjustment;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use App\Services\Stock\StockLedger;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Penyesuaian stok: diajukan dengan alasan + bukti, lalu disetujui/ditolak
 * oleh petugas lain yang berwenang. Hanya persetujuan yang mengubah stok.
 *
 * - out: kantong tercatat di stok tetapi tidak ada secara fisik → dihapusbukukan (-1)
 * - in : kantong yang dihapusbukukan ditemukan kembali → karantina (+1)
 */
class ReviewStockAdjustment
{
    public function __construct(
        protected StockLedger $ledger,
        protected AuditLogger $auditLogger,
    ) {}

    public function request(BloodComponent $component, string $direction, string $reason, string $evidencePath, User $actor): StockAdjustment
    {
        $allowed = $direction === 'out' ? config('stock.in_stock_statuses') : ['written_off'];

        if (! in_array($component->status, $allowed, true)) {
            throw ValidationException::withMessages(['direction' => 'Jenis penyesuaian tidak sesuai dengan status kantong saat ini.']);
        }

        if (StockAdjustment::query()->where('blood_component_id', $component->id)->where('status', 'pending')->exists()) {
            throw ValidationException::withMessages(['direction' => 'Masih ada pengajuan penyesuaian yang menunggu persetujuan untuk kantong ini.']);
        }

        $adjustment = StockAdjustment::query()->create([
            'blood_component_id' => $component->id,
            'direction' => $direction,
            'reason' => $reason,
            'evidence_path' => $evidencePath,
            'requested_by' => $actor->id,
        ]);

        $this->auditLogger->log('stock_adjustments.requested', $adjustment, newValues: ['component_number' => $component->component_number, 'direction' => $direction], reason: $reason);

        return $adjustment;
    }

    public function approve(StockAdjustment $adjustment, User $reviewer, ?string $note = null): StockAdjustment
    {
        $this->guard($adjustment, $reviewer);

        return DB::transaction(function () use ($adjustment, $reviewer, $note): StockAdjustment {
            $component = $adjustment->component;
            $movement = $adjustment->direction === 'out'
                ? $this->ledger->move($component, 'adjust', 'written_off', config('stock.in_stock_statuses'), $reviewer, [
                    'reason' => $adjustment->reason, 'evidence_path' => $adjustment->evidence_path, 'approved_by' => $reviewer->id,
                    'to_location_id' => null, 'component' => ['status_reason' => $adjustment->reason],
                ])
                : $this->ledger->move($component, 'adjust', 'quarantine', ['written_off'], $reviewer, [
                    'reason' => $adjustment->reason, 'evidence_path' => $adjustment->evidence_path, 'approved_by' => $reviewer->id,
                    'component' => ['status_reason' => 'Ditemukan kembali; perlu dinilai ulang.'],
                ]);

            $adjustment->forceFill(['status' => 'approved', 'reviewed_by' => $reviewer->id, 'reviewed_at' => now(), 'review_note' => $note, 'movement_id' => $movement->id])->save();
            $this->auditLogger->log('stock_adjustments.approved', $adjustment, reason: $note);

            return $adjustment;
        });
    }

    public function reject(StockAdjustment $adjustment, User $reviewer, string $note): StockAdjustment
    {
        $this->guard($adjustment, $reviewer);

        $adjustment->forceFill(['status' => 'rejected', 'reviewed_by' => $reviewer->id, 'reviewed_at' => now(), 'review_note' => $note])->save();
        $this->auditLogger->log('stock_adjustments.rejected', $adjustment, reason: $note);

        return $adjustment;
    }

    protected function guard(StockAdjustment $adjustment, User $reviewer): void
    {
        if ($adjustment->status !== 'pending') {
            throw ValidationException::withMessages(['note' => 'Pengajuan ini sudah diproses.']);
        }

        if (! $reviewer->isSuperAdmin() && $adjustment->requested_by === $reviewer->id) {
            throw ValidationException::withMessages(['note' => 'Pengajuan tidak dapat disetujui/ditolak oleh pengaju sendiri.']);
        }
    }
}
