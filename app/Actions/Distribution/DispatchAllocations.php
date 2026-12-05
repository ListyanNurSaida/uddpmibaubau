<?php

namespace App\Actions\Distribution;

use App\Actions\Stock\RecordStockMovement;
use App\Models\BloodDispatch;
use App\Models\BloodRequest;
use App\Models\BloodRequestAllocation;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use App\Services\Distribution\RequestTimeline;
use App\Services\Numbering\NumberGenerator;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Serah terima kantong ke rumah sakit. Satu-satunya jalur yang mengurangi
 * stok untuk permintaan (transaksi distribusi). Status di rumah sakit
 * dimulai dari "dikirim" — bukan "digunakan".
 */
class DispatchAllocations
{
    public function __construct(
        protected RecordStockMovement $movements,
        protected NumberGenerator $numbers,
        protected RequestTimeline $timeline,
        protected AuditLogger $auditLogger,
    ) {}

    /**
     * @param  list<int>  $allocationIds
     */
    public function handle(BloodRequest $request, array $allocationIds, string $receivedBy, ?string $transportNote, User $actor): BloodDispatch
    {
        return DB::transaction(function () use ($request, $allocationIds, $receivedBy, $transportNote, $actor): BloodDispatch {
            // Status diperiksa pada salinan terkunci, bukan model yang mungkin sudah usang.
            $request = BloodRequest::query()->lockForUpdate()->findOrFail($request->id);

            if (! $request->canAllocate()) {
                throw ValidationException::withMessages(['allocations' => 'Permintaan ini tidak dalam tahap penyiapan.']);
            }

            if ($request->hospital_id === null) {
                throw ValidationException::withMessages(['allocations' => 'Tetapkan rumah sakit tujuan yang terdaftar sebelum serah terima.']);
            }
            $allocations = BloodRequestAllocation::query()->where('blood_request_id', $request->id)->whereIn('id', $allocationIds)
                ->where('status', 'reserved')->with(['component', 'item'])->lockForUpdate()->get();

            if ($allocations->isEmpty() || $allocations->count() !== count(array_unique($allocationIds))) {
                throw ValidationException::withMessages(['allocations' => 'Pilih kantong teralokasi yang belum dikirim.']);
            }

            $dispatch = BloodDispatch::query()->create([
                'dispatch_number' => $this->numbers->next('dispatch', taken: fn (string $number) => BloodDispatch::query()->where('dispatch_number', $number)->exists()),
                'blood_request_id' => $request->id,
                'hospital_id' => $request->hospital_id,
                'dispatched_at' => now(),
                'dispatched_by' => $actor->id,
                'received_by_name' => $receivedBy,
                'transport_note' => $transportNote,
            ]);

            foreach ($allocations as $allocation) {
                $this->movements->dispatchReserved($allocation->component, $request->hospital_id, "{$request->request_number} / {$dispatch->dispatch_number}", $actor);

                $allocation->forceFill([
                    'status' => 'dispatched',
                    'dispatch_id' => $dispatch->id,
                    'hospital_status' => 'dispatched',
                    'hospital_status_at' => now(),
                    'hospital_status_by' => $actor->id,
                ])->save();

                $allocation->item->increment('dispatched_quantity');
                $this->timeline->record($request, 'dispatched', 'reserved', 'dispatched', "{$allocation->component->component_number} via {$dispatch->dispatch_number}", $actor, $allocation);
            }

            $from = $request->status;
            $complete = $request->items()->get()->every(fn ($item) => $item->dispatched_quantity >= $item->quantity);
            $request->forceFill(['status' => $complete ? 'fulfilled' : 'partially_fulfilled', 'closed_at' => $complete ? now() : null])->save();

            if ($from !== $request->status) {
                $this->timeline->record($request, 'status', $from, $request->status, "Serah terima {$dispatch->dispatch_number} diterima oleh {$receivedBy}", $actor);
            }

            $this->auditLogger->log('blood_dispatches.created', $dispatch, newValues: [
                'request_number' => $request->request_number,
                'components' => $allocations->map(fn ($allocation) => $allocation->component->component_number)->all(),
                'received_by' => $receivedBy,
            ]);

            return $dispatch;
        });
    }
}
