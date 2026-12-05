<?php

namespace App\Actions\Stock;

use App\Models\BloodComponent;
use App\Models\BloodMovement;
use App\Models\BloodRequestAllocation;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use App\Services\Stock\ReleaseRequirements;
use App\Services\Stock\StockLedger;
use App\Services\Stock\StockPicker;
use Illuminate\Validation\ValidationException;

/**
 * Transaksi stok per kantong: rilis, karantina ulang, pindah lokasi,
 * distribusi, retur, dan pemusnahan. Semua lewat StockLedger.
 */
class RecordStockMovement
{
    public function __construct(
        protected StockLedger $ledger,
        protected ReleaseRequirements $requirements,
        protected StockPicker $picker,
        protected AuditLogger $auditLogger,
    ) {}

    public function release(BloodComponent $component, User $actor): BloodMovement
    {
        $unmet = $this->requirements->unmet($component);

        if ($unmet !== []) {
            throw ValidationException::withMessages(['component' => 'Belum dapat dirilis: '.implode('; ', $unmet).'.']);
        }

        return $this->log($this->ledger->move($component, 'release', 'released', ['quarantine'], $actor, [
            'component' => ['released_by' => $actor->id, 'released_at' => now(), 'status_reason' => null],
        ]));
    }

    public function hold(BloodComponent $component, string $reason, User $actor): BloodMovement
    {
        return $this->log($this->ledger->move($component, 'quarantine', 'quarantine', ['released'], $actor, [
            'reason' => $reason,
            'component' => ['released_by' => null, 'released_at' => null, 'status_reason' => $reason],
        ]));
    }

    public function transfer(BloodComponent $component, int $locationId, ?string $reason, User $actor): BloodMovement
    {
        if ($component->storage_location_id === $locationId) {
            throw ValidationException::withMessages(['storage_location_id' => 'Lokasi tujuan sama dengan lokasi saat ini.']);
        }

        return $this->log($this->ledger->move($component, 'transfer', $component->status, config('stock.in_stock_statuses'), $actor, [
            'to_location_id' => $locationId,
            'reason' => $reason,
        ]));
    }

    /**
     * Distribusi manual ke fasilitas kesehatan. Bila kantong bukan urutan
     * pertama FEFO/FIFO, alasan wajib diisi.
     */
    public function distribute(BloodComponent $component, int $hospitalId, ?string $reference, ?string $overrideReason, User $actor): BloodMovement
    {
        if ($component->status === 'released' && $component->isExpired()) {
            throw ValidationException::withMessages(['component' => 'Kantong sudah kedaluwarsa dan tidak boleh didistribusikan.']);
        }

        $preferred = $this->picker->preferredOver($component);

        if ($preferred !== null && blank($overrideReason)) {
            throw ValidationException::withMessages([
                'override_reason' => 'Sesuai kebijakan '.strtoupper($this->picker->policy()).", kantong {$preferred->component_number} (kedaluwarsa {$preferred->expires_at->format('d/m/Y H:i')}) seharusnya dikeluarkan lebih dulu. Tuliskan alasan bila tetap memilih kantong ini.",
            ]);
        }

        return $this->log($this->ledger->move($component, 'distribute', 'distributed', ['released'], $actor, [
            'hospital_id' => $hospitalId,
            'reference' => $reference,
            'reason' => $preferred !== null ? "Tidak mengikuti urutan {$this->picker->policy()}: {$overrideReason}" : null,
            'to_location_id' => null,
            'component' => ['hospital_id' => $hospitalId],
        ]));
    }

    /**
     * Mengunci kantong rilis untuk satu permintaan (status "reserved").
     */
    public function reserve(BloodComponent $component, string $reference, ?string $note, User $actor): BloodMovement
    {
        if ($component->isExpired()) {
            throw ValidationException::withMessages(['component' => "Kantong {$component->component_number} sudah kedaluwarsa."]);
        }

        return $this->log($this->ledger->move($component, 'reserve', 'reserved', ['released'], $actor, [
            'reference' => $reference,
            'reason' => $note,
        ]));
    }

    public function unreserve(BloodComponent $component, string $reason, User $actor): BloodMovement
    {
        return $this->log($this->ledger->move($component, 'unreserve', 'released', ['reserved'], $actor, ['reason' => $reason]));
    }

    /**
     * Pengiriman kantong yang sudah dialokasikan (bagian dari serah terima).
     */
    public function dispatchReserved(BloodComponent $component, int $hospitalId, string $reference, User $actor): BloodMovement
    {
        if ($component->isExpired()) {
            throw ValidationException::withMessages(['component' => "Kantong {$component->component_number} sudah kedaluwarsa dan tidak boleh dikirim."]);
        }

        return $this->log($this->ledger->move($component, 'distribute', 'distributed', ['reserved'], $actor, [
            'hospital_id' => $hospitalId,
            'reference' => $reference,
            'to_location_id' => null,
            'component' => ['hospital_id' => $hospitalId],
        ]));
    }

    /**
     * Retur dari rumah sakit: kembali ke karantina untuk dinilai ulang.
     */
    public function return(BloodComponent $component, string $reason, int $locationId, User $actor): BloodMovement
    {
        $movement = $this->log($this->ledger->move($component, 'return', 'quarantine', ['distributed'], $actor, [
            'hospital_id' => $component->hospital_id,
            'reason' => $reason,
            'to_location_id' => $locationId,
            'component' => ['hospital_id' => null, 'released_by' => null, 'released_at' => null, 'status_reason' => "Retur: {$reason}"],
        ]));

        // Tandai kantong fisik sudah diterima kembali di UDD.
        BloodRequestAllocation::query()->where('blood_component_id', $component->id)->where('status', 'dispatched')->whereNull('return_received_at')
            ->update(['return_received_at' => now(), 'updated_at' => now()]);

        return $movement;
    }

    public function discard(BloodComponent $component, string $reason, ?string $evidencePath, User $actor): BloodMovement
    {
        return $this->log($this->ledger->move($component, 'discard', 'discarded', config('stock.in_stock_statuses'), $actor, [
            'reason' => $reason,
            'evidence_path' => $evidencePath,
            'to_location_id' => null,
            'component' => ['status_reason' => $reason],
        ]));
    }

    protected function log(BloodMovement $movement): BloodMovement
    {
        $this->auditLogger->log("blood_stock.{$movement->type}", $movement->component, newValues: [
            'component_number' => $movement->component->component_number,
            'from' => $movement->from_status,
            'to' => $movement->to_status,
            'hospital_id' => $movement->hospital_id,
        ], reason: $movement->reason);

        return $movement;
    }
}
